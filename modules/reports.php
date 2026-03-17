<?php
// reports.php - Professional Dashboard Version
require_once '../config.php';

if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../dashboard.php');
    exit();
}

// --- ALL ORIGINAL LOGICS ---
$selected_month = $_GET['month'] ?? date('Y-m');
$start_date = date('Y-m-01', strtotime($selected_month));
$end_date = date('Y-m-t', strtotime($selected_month));
$report_type = $_GET['report_type'] ?? 'sales'; 

$daily_report = []; $profit_report = []; $technician_report = [];
$accessories_report = []; $month_total_profit = 0; $total_mobile_sales = 0;

try {
    if ($report_type == 'sales' || $report_type == 'profit' || $report_type == 'monthly') {
        $daily_sales = $pdo->prepare("SELECT DATE(s.sale_date) as date, COUNT(*) as sales_count, SUM(s.total_amount) as total_sales FROM sales s WHERE s.sale_date BETWEEN ? AND ? GROUP BY DATE(s.sale_date) ORDER BY date DESC");
        $daily_sales->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $daily_report = $daily_sales->fetchAll();

        $stmt_mobiles = $pdo->prepare("SELECT SUM(total_amount) as total FROM sales WHERE (invoice_no NOT LIKE 'ACC-%') AND sale_date BETWEEN ? AND ?");
        $stmt_mobiles->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $total_mobile_sales = $stmt_mobiles->fetch()['total'] ?? 0;
    }

    if ($report_type == 'profit') {
        $profit_stmt = $pdo->prepare("SELECT s.invoice_no, s.sale_date, m.brand, m.model, m.purchase_price, s.total_amount as sale_price, (s.total_amount - m.purchase_price) as net_profit FROM sales s JOIN mobiles m ON s.mobile_id = m.id WHERE s.sale_date BETWEEN ? AND ? ORDER BY s.sale_date DESC");
        $profit_stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $profit_report = $profit_stmt->fetchAll();
        foreach ($profit_report as $row) { $month_total_profit += $row['net_profit']; }
    }

    if ($report_type == 'repairs') {
        $tech_stmt = $pdo->prepare("SELECT u.full_name, COUNT(r.id) as total_repairs, SUM(r.estimated_cost) as total_revenue FROM repairs r JOIN users u ON r.technician_id = u.id WHERE r.received_date BETWEEN ? AND ? GROUP BY r.technician_id");
        $tech_stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $technician_report = $tech_stmt->fetchAll();
    }

    if ($report_type == 'accessories') {
        $acc_stmt = $pdo->prepare("SELECT a.name, SUM(si.quantity) as total_qty, SUM(si.subtotal) as total_amount FROM sale_items si JOIN accessories a ON si.item_id = a.id JOIN sales s ON si.sale_id = s.id WHERE s.sale_date BETWEEN ? AND ? AND s.invoice_no LIKE 'ACC-%' GROUP BY a.id");
        $acc_stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        $accessories_report = $acc_stmt->fetchAll();
    }
} catch (Exception $e) { $error = $e->getMessage(); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reports Dashboard | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow: hidden; height: 100vh; }
        
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 10px 25px; flex-shrink: 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 20px; flex-grow: 1; overflow-y: auto; scrollbar-width: thin; }

        /* Report Tabs (Navigation) */
        .report-tabs { display: flex; gap: 10px; margin-bottom: 20px; }
        .report-tabs a { text-decoration: none; padding: 10px 20px; background: white; border-radius: 10px; color: #64748b; font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.02); transition: 0.3s; border: 1px solid #e2e8f0; }
        .report-tabs a.active { background: var(--accent); color: white; border-color: var(--accent); }

        .card-custom { background: white; border-radius: 12px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header-custom { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; font-weight: 700; display: flex; align-items: center; justify-content: space-between; }
        
        .stat-box { padding: 20px; border-radius: 12px; background: white; border-left: 4px solid var(--accent); }
        .table thead th { background: #f8fafc; color: #64748b; font-size: 0.75rem; text-transform: uppercase; padding: 15px; border: none; position: sticky; top: 0; z-index: 10; }
        .table tbody td { padding: 15px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase"></i> Business Reports</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        
        <div class="report-tabs">
            <a href="?report_type=sales&month=<?php echo $selected_month; ?>" class="<?php echo $report_type=='sales'?'active':''; ?>">Sales</a>
            <a href="?report_type=profit&month=<?php echo $selected_month; ?>" class="<?php echo $report_type=='profit'?'active':''; ?>">Profit Analysis</a>
            <a href="?report_type=repairs&month=<?php echo $selected_month; ?>" class="<?php echo $report_type=='repairs'?'active':''; ?>">Repairs</a>
            <a href="?report_type=accessories&month=<?php echo $selected_month; ?>" class="<?php echo $report_type=='accessories'?'active':''; ?>">Accessories</a>
            <a href="?report_type=monthly&month=<?php echo $selected_month; ?>" class="<?php echo $report_type=='monthly'?'active':''; ?>">Monthly</a>
        </div>

        <div class="row g-3">
            <div class="col-12">
                <div class="card-custom p-3">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="report_type" value="<?php echo $report_type; ?>">
                        <div class="col-md-3">
                            <label class="small fw-bold text-muted mb-1">Select Report Month</label>
                            <input type="month" name="month" class="form-control form-control-sm" value="<?php echo $selected_month; ?>" onchange="this.form.submit()">
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-md-4">
                <div class="stat-box">
                    <div class="small text-muted fw-bold">TOTAL REVENUE</div>
                    <div class="h4 fw-bold mb-0">Rs. <?php echo number_format($total_mobile_sales); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box" style="border-left-color: #10b981;">
                    <div class="small text-muted fw-bold">TOTAL PROFIT</div>
                    <div class="h4 fw-bold mb-0 text-success">Rs. <?php echo number_format($month_total_profit); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box" style="border-left-color: #3b82f6;">
                    <div class="small text-muted fw-bold">TOTAL ENTRIES</div>
                    <div class="h4 fw-bold mb-0 text-primary"><?php echo count($profit_report) ?: count($daily_report); ?> Record(s)</div>
                </div>
            </div>

            <div class="col-12 mt-3">
                <div class="card-custom overflow-hidden">
                    <div class="card-header-custom">
                        <span class="text-uppercase small fw-bold text-muted"><i class="fas fa-table me-2"></i> Detailed View</span>
                    </div>
                    <div class="table-responsive" style="max-height: 500px;">
                        <table class="table table-hover mb-0">
                            <?php if ($report_type == 'profit'): ?>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Invoice #</th>
                                        <th>Product</th>
                                        <th>Purchased</th>
                                        <th>Sold At</th>
                                        <th class="text-end">Net Profit</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($profit_report as $row): ?>
                                    <tr>
                                        <td><?php echo date('d M, Y', strtotime($row['sale_date'])); ?></td>
                                        <td class="fw-bold text-muted">#<?php echo $row['invoice_no']; ?></td>
                                        <td><span class="badge bg-light text-dark"><?php echo $row['brand']; ?></span> <?php echo $row['model']; ?></td>
                                        <td class="text-muted">Rs. <?php echo number_format($row['purchase_price']); ?></td>
                                        <td class="fw-bold">Rs. <?php echo number_format($row['sale_price']); ?></td>
                                        <td class="text-end text-success fw-bold">Rs. <?php echo number_format($row['net_profit']); ?></td>
                                        <td class="text-center">
                                            <button class="btn btn-sm btn-outline-primary" onclick="viewInvoice('<?php echo $row['invoice_no']; ?>')">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type == 'sales'): ?>
                                <thead><tr><th>Date</th><th>Quantity</th><th class="text-end">Total Revenue</th></tr></thead>
                                <tbody>
                                    <?php foreach ($daily_report as $row): ?>
                                    <tr>
                                        <td class="fw-bold"><?php echo date('d M, Y', strtotime($row['date'])); ?></td>
                                        <td><?php echo $row['sales_count']; ?> Items</td>
                                        <td class="text-end fw-bold">Rs. <?php echo number_format($row['total_sales']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type == 'repairs'): ?>
                                <thead><tr><th>Technician Name</th><th>Jobs Done</th><th class="text-end">Revenue</th></tr></thead>
                                <tbody>
                                    <?php foreach ($technician_report as $row): ?>
                                    <tr>
                                        <td class="fw-bold"><?php echo $row['full_name']; ?></td>
                                        <td><?php echo $row['total_repairs']; ?> Repairs</td>
                                        <td class="text-end fw-bold">Rs. <?php echo number_format($row['total_revenue']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            <?php endif; ?>
                        </table>
                        <?php if(empty($profit_report) && empty($daily_report)): ?>
                            <div class="p-5 text-center text-muted">No data available for this month.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Invoice Modal -->
<div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Invoice Detail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="invoiceFrame" src="" style="width: 100%; height: 600px; border: none;"></iframe>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="printInvoice()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function viewInvoice(invoiceNo) {
    const frame = document.getElementById('invoiceFrame');
    frame.src = 'invoice_print.php?invoice=' + invoiceNo;
    const modal = new bootstrap.Modal(document.getElementById('invoiceModal'));
    modal.show();
}

function printInvoice() {
    const frame = document.getElementById('invoiceFrame');
    if (frame.contentWindow) {
        frame.contentWindow.print();
    }
}
</script>
</body>
</html>
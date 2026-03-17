<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

// --- ALL ORIGINAL LOGICS (UNTOUCHED) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_expense'])) {
    $category = $_POST['category'];
    $description = $_POST['description'];
    $amount = $_POST['amount'];
    $expense_date = $_POST['expense_date'];
    $paid_to = $_POST['paid_to'];
    
    $stmt = $pdo->prepare("INSERT INTO expenses (category, description, amount, expense_date, paid_to, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt->execute([$category, $description, $amount, $expense_date, $paid_to, $_SESSION['user_id']])) {
        $success = "Expense added successfully!";
    }
}

if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    header("Location: expenses.php?success=Deleted");
    exit();
}

// Filter Logic
$selected_month = $_GET['month'] ?? date('Y-m');
$stmt = $pdo->prepare("SELECT e.*, u.username FROM expenses e JOIN users u ON e.created_by = u.id WHERE DATE_FORMAT(e.expense_date, '%Y-%m') = ? ORDER BY e.expense_date DESC");
$stmt->execute([$selected_month]);
$expenses = $stmt->fetchAll();

$total_expense = 0;
foreach($expenses as $ex) { $total_expense += $ex['amount']; }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expense Management | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow: hidden; height: 100vh; }
        
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 10px 25px; flex-shrink: 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 20px; flex-grow: 1; overflow-y: auto; scrollbar-width: thin; }
        
        .card-custom { background: white; border-radius: 12px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header-custom { padding: 12px 15px; border-bottom: 1px solid #f1f5f9; font-weight: 700; display: flex; align-items: center; justify-content: space-between; }
        
        .form-label { font-size: 0.75rem; font-weight: 700; color: #64748b; margin-bottom: 2px; }
        .form-control-sm { border-radius: 6px; }

        .btn-action { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; border: none; transition: 0.2s; text-decoration: none; }
        .btn-edit { background: #eff6ff; color: #1d4ed8; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        
        .stat-card { border-left: 4px solid var(--accent); padding: 15px; background: white; border-radius: 10px; }
        .sticky-thead { position: sticky; top: 0; background: #f8fafc; z-index: 10; }
        .table thead th { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; border: none; padding: 12px; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase">Expense Tracker</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        <?php if (isset($success)): ?>
            <div class="alert alert-success border-0 py-2 small shadow-sm"><i class="fas fa-check-circle me-1"></i> <?php echo $success; ?></div>
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-plus-circle text-pink me-1" style="color:var(--accent)"></i> Add New Expense</span>
                    </div>
                    <div class="card-body p-3">
                        <form method="POST">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label">Category</label>
                                    <select name="category" class="form-select form-select-sm" required>
                                        <option value="Shop Rent">Shop Rent</option>
                                        <option value="Electricity Bill">Electricity Bill</option>
                                        <option value="Staff Salary">Staff Salary</option>
                                        <option value="Tea & Refreshment">Tea & Refreshment</option>
                                        <option value="Internet/Phone">Internet/Phone</option>
                                        <option value="Others">Others</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Description</label>
                                    <input type="text" name="description" class="form-control form-control-sm" placeholder="e.g. Monthly Rent" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Amount</label>
                                    <input type="number" name="amount" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Date</label>
                                    <input type="date" name="expense_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Paid To</label>
                                    <input type="text" name="paid_to" class="form-control form-control-sm" placeholder="Person/Shop name">
                                </div>
                            </div>
                            <button type="submit" name="add_expense" class="btn btn-dark w-100 fw-bold mt-3 btn-sm py-2 text-uppercase">Save Expense</button>
                        </form>
                    </div>
                </div>

                <div class="stat-card shadow-sm">
                    <div class="small fw-bold text-muted text-uppercase">Total Month Expense</div>
                    <div class="h3 fw-bold mb-0 text-danger">Rs. <?php echo number_format($total_expense); ?></div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card-custom p-3 mb-3">
                    <form method="GET" class="row g-2 align-items-center">
                        <div class="col-auto"><label class="small fw-bold text-muted">Filter Month:</label></div>
                        <div class="col-auto">
                            <input type="month" name="month" class="form-control form-control-sm" value="<?php echo $selected_month; ?>" onchange="this.form.submit()">
                        </div>
                    </form>
                </div>

                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-list text-pink me-1" style="color:var(--accent)"></i> Expense History</span>
                        <span class="badge bg-light text-dark"><?php echo date('F Y', strtotime($selected_month)); ?></span>
                    </div>
                    <div class="table-responsive" style="max-height: 500px;">
                        <table class="table table-hover mb-0">
                            <thead class="sticky-thead">
                                <tr>
                                    <th>Date</th>
                                    <th>Category & Detail</th>
                                    <th>Amount</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($expenses)): ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">No expenses recorded for this month.</td></tr>
                                <?php else: foreach ($expenses as $e): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?php echo date('d M', strtotime($e['expense_date'])); ?></div>
                                        <div class="small text-muted"><?php echo date('Y', strtotime($e['expense_date'])); ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-bold"><?php echo $e['category']; ?></div>
                                        <div class="small text-muted"><?php echo $e['description']; ?></div>
                                    </td>
                                    <td class="fw-bold text-danger">Rs. <?php echo number_format($e['amount']); ?></td>
                                    <td class="text-end">
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a href="?delete=<?php echo $e['id']; ?>" class="btn-action btn-delete" onclick="return confirm('Delete this record?')">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
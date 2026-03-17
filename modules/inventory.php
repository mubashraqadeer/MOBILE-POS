<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin() && !isManager()) {
    $_SESSION['error'] = "Access denied.";
    header('Location: dashboard.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$message = $_GET['message'] ?? '';
$error = '';

// --- 1. LOGIC: Clear Specific Alert ---
if (isset($_GET['clear_alert'])) {
    $alert_id = intval($_GET['clear_alert']);
    if(!isset($_SESSION['cleared_alerts'])) $_SESSION['cleared_alerts'] = [];
    if(!in_array($alert_id, $_SESSION['cleared_alerts'])) {
        $_SESSION['cleared_alerts'][] = $alert_id;
    }
    header('Location: inventory.php?message=' . urlencode("Alert cleared"));
    exit();
}

// --- 2. LOGIC: Adjust Stock (Actions Fix) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_stock'])) {
    $mobile_id = intval($_POST['mobile_id']);
    $type = $_POST['adjustment_type'];
    $qty = intval($_POST['quantity']);
    
    try {
        $stmt = $pdo->prepare("SELECT quantity FROM mobiles WHERE id = ?");
        $stmt->execute([$mobile_id]);
        $current = $stmt->fetchColumn();
        
        if ($type == 'add') $new_qty = $current + $qty;
        elseif ($type == 'remove') $new_qty = max(0, $current - $qty);
        else $new_qty = max(0, $qty); // correct/set fixed

        $update = $pdo->prepare("UPDATE mobiles SET quantity = ?, status = ? WHERE id = ?");
        $update->execute([$new_qty, ($new_qty > 0 ? 'available' : 'sold'), $mobile_id]);
        
        header('Location: inventory.php?message=' . urlencode("Stock updated successfully"));
        exit();
    } catch(PDOException $e) { $error = $e->getMessage(); }
}

// Fetch Inventory
$search = $_GET['search'] ?? '';
$sql = "SELECT * FROM mobiles WHERE 1=1";
$params = [];
if (!empty($search)) {
    $sql .= " AND (brand LIKE ? OR model LIKE ? OR imei1 LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}
$sql .= " ORDER BY id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$mobiles = $stmt->fetchAll();

// --- 3. FIXING THE SQL ERROR (Alerts Logic) ---
$cleared = $_SESSION['cleared_alerts'] ?? [0];
if (empty($cleared)) { $cleared = [0]; }
$placeholders = implode(',', array_fill(0, count($cleared), '?'));

// Query to get low stock or out of stock items
$alert_sql = "SELECT * FROM mobiles WHERE (quantity <= min_stock_alert OR quantity = 0) AND id NOT IN ($placeholders) LIMIT 5";
$alert_stmt = $pdo->prepare($alert_sql);
$alert_stmt->execute($cleared); // Pass the array here
$alerts = $alert_stmt->fetchAll();

$stats = $pdo->query("SELECT COUNT(*) as total, SUM(quantity) as items, SUM(purchase_price * quantity) as value FROM mobiles")->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f4f7f6; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 260px; transition: 0.3s; }
        /* Professional Pink Navbar */
        .top-navbar { background: var(--accent); color: white; padding: 15px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-card { border: none; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-left: 5px solid var(--accent); background: white; padding: 20px; }
        .table-container { background: white; border-radius: 15px; padding: 25px; box-shadow: 0 0 20px rgba(0,0,0,0.02); }
        .alert-item { border-left: 4px solid #ffc107; background: #fffcf0; padding: 12px; border-radius: 8px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; }
        .btn-pink { background: var(--accent); color: white; border: none; font-weight: 600; padding: 10px 20px; border-radius: 8px; }
        .btn-pink:hover { background: #0d9488; color: white; }
        .imei-badge { background: #e9ecef; font-family: monospace; font-size: 12px; padding: 3px 8px; border-radius: 4px; color: #495057; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase">Inventory Management</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="p-4">
        <?php if($message): ?>
            <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="text-muted small fw-bold text-uppercase">Inventory Value</div>
                    <h3 class="fw-bold mb-0">Rs. <?php echo number_format($stats['value'] ?? 0); ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card" style="border-left-color: #0d6efd;">
                    <div class="text-muted small fw-bold text-uppercase">Total Units</div>
                    <h3 class="fw-bold mb-0"><?php echo number_format($stats['items'] ?? 0); ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card" style="border-left-color: #ffc107;">
                    <div class="text-muted small fw-bold text-uppercase">Pending Alerts</div>
                    <h3 class="fw-bold mb-0 text-warning"><?php echo count($alerts); ?></h3>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-9">
                <div class="table-container">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h6 class="fw-bold mb-0 text-muted">STOCK MASTER LIST</h6>
                        <form method="GET" class="d-flex gap-2">
                            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search IMEI/Brand..." value="<?php echo htmlspecialchars($search); ?>">
                            <button class="btn btn-dark btn-sm px-3">Filter</button>
                        </form>
                    </div>

                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th>IMEI</th>
                                    <th class="text-center">Stock</th>
                                    <th>Pricing</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($mobiles as $m): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?php echo $m['brand']; ?></div>
                                        <div class="small text-muted"><?php echo $m['model']; ?> | <?php echo $m['storage']; ?></div>
                                    </td>
                                    <td><span class="imei-badge"><?php echo $m['imei1']; ?></span></td>
                                    <td class="text-center">
                                        <span class="badge rounded-pill <?php echo ($m['quantity'] <= $m['min_stock_alert']) ? 'bg-danger' : 'bg-success'; ?>">
                                            <?php echo $m['quantity']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="small text-muted">Cost: <?php echo number_format($m['purchase_price']); ?></div>
                                        <div class="fw-bold text-dark">Sale: <?php echo number_format($m['sale_price']); ?></div>
                                    </td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-primary border-0 fw-bold" onclick="openAdjustModal(<?php echo $m['id']; ?>, '<?php echo addslashes($m['brand'].' '.$m['model']); ?>', <?php echo $m['quantity']; ?>)">
                                            <i class="fas fa-edit me-1"></i> ADJUST
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-3">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-white py-3 border-0">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-bell text-warning me-2"></i>NOTIFICATIONS</h6>
                    </div>
                    <div class="card-body px-3">
                        <?php if(empty($alerts)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle text-success mb-2 d-block" style="font-size: 2rem;"></i>
                                <span class="text-muted small">No Stock Alerts</span>
                            </div>
                        <?php endif; ?>
                        <?php foreach($alerts as $a): ?>
                        <div class="alert-item">
                            <div>
                                <div class="fw-bold small"><?php echo $a['brand']; ?></div>
                                <div class="text-danger small fw-bold">Qty: <?php echo $a['quantity']; ?> left</div>
                            </div>
                            <a href="?clear_alert=<?php echo $a['id']; ?>" class="btn btn-sm text-muted">
                                <i class="fas fa-times-circle"></i>
                            </a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="adjustModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header bg-light border-0">
                <h6 class="fw-bold mb-0">Update Stock: <span id="adjName" class="text-primary"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <input type="hidden" name="mobile_id" id="adjId">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Adjustment Method</label>
                        <select name="adjustment_type" class="form-select shadow-sm">
                            <option value="add">Add Units (+)</option>
                            <option value="remove">Remove Units (-)</option>
                            <option value="correct">Set New Fixed Total (=)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Quantity Change</label>
                        <input type="number" name="quantity" class="form-control shadow-sm" required min="1">
                        <div class="mt-2 small">Current Balance: <span id="adjCurrent" class="badge bg-light text-dark border"></span></div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="submit" name="adjust_stock" class="btn btn-pink w-100 py-2">SAVE CHANGES</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const adjModal = new bootstrap.Modal(document.getElementById('adjustModal'));
    function openAdjustModal(id, name, qty) {
        document.getElementById('adjId').value = id;
        document.getElementById('adjName').innerText = name;
        document.getElementById('adjCurrent').innerText = qty;
        adjModal.show();
    }
</script>
</body>
</html>
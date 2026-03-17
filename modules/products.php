<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? 0;
$message = $_GET['message'] ?? '';
$error = '';

// --- DELETE LOGIC ---
if (isset($_GET['delete_id'])) {
    $del_id = intval($_GET['delete_id']);
    try {
        $stmt = $pdo->prepare("DELETE FROM mobiles WHERE id = ?");
        $stmt->execute([$del_id]);
        header('Location: products.php?message=' . urlencode("Product deleted successfully!"));
        exit();
    } catch(PDOException $e) { $error = "Delete Error: " . $e->getMessage(); }
}

$upload_dir = '../uploads/mobiles/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// --- ADD & UPDATE LOGIC ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_product'])) {
        $brand = trim($_POST['brand']);
        $model = trim($_POST['model']);
        $imei = trim($_POST['imei'] ?? '');
        $imei2 = trim($_POST['imei2'] ?? '');
        $color = trim($_POST['color']);
        $storage = trim($_POST['storage']); 
        $battery_health = trim($_POST['battery_health'] ?? ''); 
        $purchase_price = floatval($_POST['purchase_price']);
        $sale_price = floatval($_POST['sale_price']);
        $warranty_period = intval($_POST['warranty_period']);
        $quantity = intval($_POST['quantity']);
        $min_stock_alert = intval($_POST['min_stock_alert']);
        $description = trim($_POST['description'] ?? '');
        $product_id = $_POST['product_id'] ?? '';
        
        $image = $_POST['old_image'] ?? '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $file_extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $file_name = 'mobile_' . time() . '_' . uniqid() . '.' . $file_extension;
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $file_name)) {
                $image = 'uploads/mobiles/' . $file_name;
            }
        }
        
        try {
            if (!empty($product_id)) {
                $sql = "UPDATE mobiles SET brand=?, model=?, imei1=?, imei2=?, storage=?, battery_health=?, color=?, warranty_period=?, 
                        purchase_price=?, sale_price=?, quantity=?, min_stock_alert=?, description=?, image=? WHERE id=?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$brand, $model, $imei, $imei2, $storage, $battery_health, $color, $warranty_period, $purchase_price, $sale_price, $quantity, $min_stock_alert, $description, $image, $product_id]);
                $msg = "Product updated successfully!";
            } else {
                $sql = "INSERT INTO mobiles (brand, model, imei1, imei2, storage, battery_health, color, warranty_period, 
                        purchase_price, sale_price, quantity, min_stock_alert, description, image, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'available', NOW())";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$brand, $model, $imei ?: null, $imei2 ?: null, $storage, $battery_health, $color, $warranty_period, $purchase_price, $sale_price, $quantity, $min_stock_alert, $description ?: null, $image ?: null]);
                $msg = "Product added successfully!";
            }
            header('Location: products.php?message=' . urlencode($msg));
            exit();
        } catch(PDOException $e) { $error = "Error: " . $e->getMessage(); }
    }
}

// Fetch Logic
$search = $_GET['search'] ?? '';
$query = "SELECT * FROM mobiles WHERE 1=1";
$params = [];
if (!empty($search)) {
    $query .= " AND (brand LIKE ? OR model LIKE ? OR imei1 LIKE ? OR imei2 LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%", "%$search%"];
}
$query .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Stats
$total_products = $pdo->query("SELECT COUNT(*) FROM mobiles")->fetchColumn();
$low_stock = $pdo->query("SELECT COUNT(*) FROM mobiles WHERE quantity <= min_stock_alert AND quantity > 0")->fetchColumn();
$out_of_stock = $pdo->query("SELECT COUNT(*) FROM mobiles WHERE quantity = 0")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mobile Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f4f7f6; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 260px; transition: 0.3s; }
        .top-navbar { background: var(--accent); color: white; padding: 15px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-card { border: none; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); transition: 0.3s; border-left: 5px solid; }
        .card-1 { border-left-color: #0d6efd; }
        .card-2 { border-left-color: #ffc107; }
        .card-3 { border-left-color: #dc3545; }
        .table-container { background: white; border-radius: 15px; padding: 20px; box-shadow: 0 0 20px rgba(0,0,0,0.02); }
        .table thead th { background: #f8f9fa; color: #6c757d; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; padding: 12px; border: none; }
        .table tbody td { padding: 12px; vertical-align: middle; border-bottom: 1px solid #f1f1f1; font-size: 13px; }
        .btn-pink { background: var(--accent); color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; }
        .spec-badge { background: #e9ecef; color: #495057; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; }
        .warranty-tag { color: #0d9488; font-weight: 700; font-size: 12px; }
        .battery-badge { background: #d1fae5; color: #065f46; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">MOBILE MANAGEMENT</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="p-4">
        <?php if($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i> <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4 text-center">
            <div class="col-md-4">
                <div class="stat-card card-1 bg-white p-3"><div class="text-muted small fw-bold">TOTAL PRODUCTS</div><h3 class="fw-bold mb-0"><?php echo $total_products; ?></h3></div>
            </div>
            <div class="col-md-4">
                <div class="stat-card card-2 bg-white p-3"><div class="text-muted small fw-bold">LOW STOCK</div><h3 class="fw-bold mb-0 text-warning"><?php echo $low_stock; ?></h3></div>
            </div>
            <div class="col-md-4">
                <div class="stat-card card-3 bg-white p-3"><div class="text-muted small fw-bold">OUT OF STOCK</div><h3 class="fw-bold mb-0 text-danger"><?php echo $out_of_stock; ?></h3></div>
            </div>
        </div>

        <div class="table-container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <form method="GET" class="d-flex gap-2 w-50">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control" placeholder="Search by Brand, Model or IMEI..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <button type="submit" class="btn btn-dark px-4">Search</button>
                </form>
                <button class="btn btn-pink" onclick="openAddModal()">
                    <i class="fas fa-plus-circle me-2"></i> ADD NEW PRODUCT
                </button>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Brand & Model</th>
                            <th>Specs (Storage/Color/Battery)</th>
                            <th>IMEI Info</th>
                            <th>Warranty</th>
                            <th>Pricing</th>
                            <th>Stock</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($products as $p): ?>
                        <tr>
                            <td><img src="../<?php echo $p['image'] ?: 'assets/img/no-image.png'; ?>" class="rounded" style="width: 45px; height: 45px; object-fit: cover;"></td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo $p['brand']; ?></div>
                                <div class="text-muted small"><?php echo $p['model']; ?></div>
                            </td>
                            <td>
                                <span class="spec-badge"><?php echo $p['storage']; ?></span>
                                <div class="mt-1 small text-muted"><i class="fas fa-palette me-1"></i><?php echo $p['color']; ?></div>
                                <?php if($p['battery_health']): ?>
                                    <div class="mt-1"><span class="battery-badge"><i class="fas fa-battery-three-quarters me-1"></i><?php echo $p['battery_health']; ?>%</span></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="small"><strong>I1:</strong> <?php echo $p['imei1']; ?></div>
                                <div class="small"><strong>I2:</strong> <?php echo $p['imei2'] ?: '-'; ?></div>
                            </td>
                            <td>
                                <div class="warranty-tag"><i class="fas fa-shield-alt me-1"></i><?php echo $p['warranty_period']; ?> Months</div>
                            </td>
                            <td>
                                <div class="small text-muted">P: Rs.<?php echo number_format($p['purchase_price']); ?></div>
                                <div class="fw-bold text-success">S: Rs.<?php echo number_format($p['sale_price']); ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill <?php echo ($p['quantity'] <= $p['min_stock_alert']) ? 'bg-danger' : 'bg-primary'; ?>">
                                    Qty: <?php echo $p['quantity']; ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-light btn-sm text-primary border" onclick='openEditModal(<?php echo json_encode($p); ?>)'>
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete_id=<?php echo $p['id']; ?>" class="btn btn-light btn-sm text-danger border ms-1" onclick="return confirm('Delete this product?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addMobileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow-lg border-0" style="border-radius: 15px;">
            <div class="modal-header bg-light border-0 px-4 py-3">
                <h5 class="fw-bold mb-0" id="modalTitleText">Add New Mobile Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="" method="POST" enctype="multipart/form-data" id="mobileForm">
                <input type="hidden" name="product_id" id="form_product_id">
                <input type="hidden" name="old_image" id="form_old_image">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Brand *</label>
                            <input type="text" name="brand" id="form_brand" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Model *</label>
                            <input type="text" name="model" id="form_model" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">IMEI 1</label>
                            <div class="input-group">
                                <input type="text" name="imei" id="imeiInput" class="form-control" placeholder="Scan IMEI 1">
                                <span class="input-group-text"><i class="fas fa-barcode"></i></span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">IMEI 2</label>
                            <div class="input-group">
                                <input type="text" name="imei2" id="imei2Input" class="form-control" placeholder="Scan IMEI 2">
                                <span class="input-group-text"><i class="fas fa-barcode"></i></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Storage *</label>
                            <input type="text" name="storage" id="form_storage" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Battery Health (%)</label>
                            <div class="input-group">
                                <input type="number" name="battery_health" id="form_battery_health" class="form-control" min="0" max="100" placeholder="85">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Color *</label>
                            <input type="text" name="color" id="form_color" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Quantity *</label>
                            <input type="number" name="quantity" id="form_quantity" class="form-control" value="1" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Min Stock *</label>
                            <input type="number" name="min_stock_alert" id="form_min_stock" class="form-control" value="2" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Warranty (Mo) *</label>
                            <input type="number" name="warranty_period" id="form_warranty" class="form-control" value="12" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Purchase Price *</label>
                            <input type="number" name="purchase_price" id="form_p_price" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sale Price *</label>
                            <input type="number" name="sale_price" id="form_s_price" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Product Image</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 p-3">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="save_product" class="btn btn-pink px-5">Save Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Scanner Logic
    document.addEventListener('DOMContentLoaded', function() {
        let scannerBuffer = '';
        let lastKeyTime = Date.now();

        document.addEventListener('keypress', function(e) {
            const currentTime = Date.now();
            if (currentTime - lastKeyTime < 50 && e.key === 'Enter') {
                const activeElement = document.activeElement;
                if (activeElement && (activeElement.id === 'imeiInput' || activeElement.id === 'imei2Input')) {
                } else if (scannerBuffer.length >= 10) {
                    const targetInput = document.getElementById('imeiInput');
                    targetInput.focus();
                    targetInput.value = scannerBuffer;
                }
                scannerBuffer = '';
            } else if (e.key.length === 1) {
                scannerBuffer += e.key;
            }
            lastKeyTime = currentTime;
        });
    });

    const mobileModal = new bootstrap.Modal(document.getElementById('addMobileModal'));

    function openAddModal() {
        document.getElementById('modalTitleText').innerText = "Add New Mobile Product";
        document.getElementById('mobileForm').reset();
        document.getElementById('form_product_id').value = "";
        document.getElementById('form_old_image').value = "";
        mobileModal.show();
    }

    function openEditModal(p) {
        document.getElementById('modalTitleText').innerText = "Edit: " + p.brand + " " + p.model;
        document.getElementById('form_product_id').value = p.id;
        document.getElementById('form_brand').value = p.brand;
        document.getElementById('form_model').value = p.model;
        document.getElementById('imeiInput').value = p.imei1;
        document.getElementById('imei2Input').value = p.imei2;
        document.getElementById('form_storage').value = p.storage;
        document.getElementById('form_battery_health').value = p.battery_health;
        document.getElementById('form_color').value = p.color;
        document.getElementById('form_quantity').value = p.quantity;
        document.getElementById('form_min_stock').value = p.min_stock_alert;
        document.getElementById('form_warranty').value = p.warranty_period;
        document.getElementById('form_p_price').value = p.purchase_price;
        document.getElementById('form_s_price').value = p.sale_price;
        document.getElementById('form_old_image').value = p.image;
        mobileModal.show();
    }
</script>
</body>
</html>
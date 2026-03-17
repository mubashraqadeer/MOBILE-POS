<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$success = '';
$error = '';

// --- ACTIONS LOGIC ---

// 1. Add Accessory
if (isset($_POST['add_accessory'])) {
    $name = $_POST['name'];
    $category = $_POST['category'];
    $purchase_price = $_POST['purchase_price'];
    $sale_price = $_POST['sale_price'];
    $quantity = $_POST['quantity'];
    $min_stock = $_POST['min_stock'];
    
    $image_name = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $image_name = time() . '.' . $ext;
        move_uploaded_file($_FILES['image']['tmp_name'], '../uploads/accessories/' . $image_name);
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO accessories (name, category, purchase_price, sale_price, quantity, min_stock, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $category, $purchase_price, $sale_price, $quantity, $min_stock, $image_name]);
        $success = "Accessory added successfully!";
    } catch (PDOException $e) { $error = "Error: " . $e->getMessage(); }
}

// 2. Update Accessory
if (isset($_POST['update_accessory'])) {
    $id = $_POST['id'];
    $name = $_POST['name'];
    $category = $_POST['category'];
    $purchase_price = $_POST['purchase_price'];
    $sale_price = $_POST['sale_price'];
    $quantity = $_POST['quantity'];
    $min_stock = $_POST['min_stock'];

    try {
        $stmt = $pdo->prepare("UPDATE accessories SET name=?, category=?, purchase_price=?, sale_price=?, quantity=?, min_stock=? WHERE id=?");
        $stmt->execute([$name, $category, $purchase_price, $sale_price, $quantity, $min_stock, $id]);
        $success = "Updated successfully!";
    } catch (PDOException $e) { $error = "Update Error: " . $e->getMessage(); }
}

// 3. Delete Logic
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $pdo->prepare("DELETE FROM accessories WHERE id = ?")->execute([$id]);
    header("Location: accessories.php");
    exit();
}

// Fetch Data
$accessories = $pdo->query("SELECT * FROM accessories ORDER BY id DESC")->fetchAll();
$low_stock_count = $pdo->query("SELECT COUNT(*) FROM accessories WHERE quantity <= min_stock")->fetchColumn();
$total_val = $pdo->query("SELECT SUM(quantity * purchase_price) as total_inv FROM accessories")->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Accessories - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', sans-serif; }
        .main-wrapper { margin-left: 240px; } 
              .top-navbar { background: #0d9488; color: white; padding: 15px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-card { background: white; border-radius: 8px; padding: 20px; border-left: 5px solid  box-shadow: 0 2px 5px rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; }
        .custom-card { border: none; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); background: white; }
        .accessory-img-wrapper { width: 45px; height: 45px; border-radius: 8px; overflow: hidden; border: 1px solid #eee; }
        .accessory-img-wrapper img { width: 100%; height: 100%; object-fit: cover; }
    </style>
</head>
<body>
    <?php include_once '../includes/sidebar.php'; ?>

    <div class="main-wrapper">
        <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 ms-3 fw-bold">ACCESSORIES MANAGEMENT</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

        <div class="p-4">
            <?php if($success): ?> <div class="alert alert-success"><?php echo $success; ?></div> <?php endif; ?>
            
            <div class="row g-3 mb-4 ms-2">
                <div class="col-md-4"><div class="stat-card"><div><div class="small fw-bold text-muted">TOTAL</div><div class="h5 mb-0 fw-bold"><?php echo count($accessories); ?> Items</div></div><i class="fas fa-boxes fa-2x text-light"></i></div></div>
                <div class="col-md-4"><div class="stat-card" style="border-left-color: #e74a3b;"><div><div class="small fw-bold text-muted">LOW STOCK</div><div class="h5 mb-0 fw-bold text-danger"><?php echo $low_stock_count; ?></div></div><i class="fas fa-exclamation-triangle fa-2x text-light"></i></div></div>
                <div class="col-md-4"><div class="stat-card" style="border-left-color: #1cc88a;"><div><div class="small fw-bold text-muted">TOTAL VALUE</div><div class="h5 mb-0 fw-bold">Rs. <?php echo number_format($total_val['total_inv'] ?? 0); ?></div></div><i class="fas fa-wallet fa-2x text-light"></i></div></div>
            </div>

            <div class="custom-card ms-3">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="m-0 fw-bold text-primary">Inventory List</h6>
                    <button class="btn btn-sm" style="background-color: #0d9488; color: white;" data-bs-toggle="modal" data-bs-target="#addModal"><i class="fas fa-plus me-2"></i>Add Accessory</button>
                </div>
                <div class="table-responsive p-3">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Category</th>
                                <th>Stock</th>
                                <th>Pricing</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($accessories as $item): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="accessory-img-wrapper me-2">
                                            <img src="../uploads/accessories/<?php echo $item['image'] ?: 'default.png'; ?>" onerror="this.src='https://via.placeholder.com/50'">
                                        </div>
                                        <div><strong><?php echo htmlspecialchars($item['name']); ?></strong><br><small class="text-muted">#<?php echo $item['id']; ?></small></div>
                                    </div>
                                </td>
                                <td><span class="badge bg-light text-dark"><?php echo htmlspecialchars($item['category']); ?></span></td>
                                <td>
                                    <span class="fw-bold <?php echo ($item['quantity'] <= $item['min_stock']) ? 'text-danger' : 'text-success'; ?>">
                                        <?php echo $item['quantity']; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-primary fw-bold">Sale. <?php echo number_format($item['sale_price']); ?></span><br>
                                    <small class="text-muted">Cost: <?php echo number_format($item['purchase_price']); ?></small>
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary edit-btn" 
                                            data-bs-toggle="modal" data-bs-target="#editModal"
                                            data-id="<?php echo $item['id']; ?>"
                                            data-name="<?php echo $item['name']; ?>"
                                            data-cat="<?php echo $item['category']; ?>"
                                            data-purchase="<?php echo $item['purchase_price']; ?>"
                                            data-sale="<?php echo $item['sale_price']; ?>"
                                            data-qty="<?php echo $item['quantity']; ?>"
                                            data-min="<?php echo $item['min_stock']; ?>">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="?delete=<?php echo $item['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this item?')"><i class="fas fa-trash"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content border-0">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header  text-white" style="background-color: #0d9488;"><h5 class="modal-title">Add Accessory</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label small fw-bold">Product Name</label><input type="text" name="name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Category</label><input type="text" name="category" class="form-control" placeholder="e.g. Charger, Cover"></div>
                    <div class="row">
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Cost Price</label><input type="number" name="purchase_price" class="form-control" required></div>
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Sale Price</label><input type="number" name="sale_price" class="form-control" required></div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Stock Qty</label><input type="number" name="quantity" class="form-control" value="0"></div>
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Min Stock</label><input type="number" name="min_stock" class="form-control" value="5"></div>
                    </div>
                    <div class="mb-3"><label class="form-label small fw-bold">Image</label><input type="file" name="image" class="form-control"></div>
                </div>
                <div class="modal-footer"><button type="submit" name="add_accessory" class="btn  w-100" style="background-color: #0d9488;">Save Product</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content border-0">
            <form method="POST">
                <div class="modal-header  text-white" style="background-color: #0d9488;"><h5 class="modal-title">Update Accessory</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="mb-3"><label class="form-label small fw-bold">Product Name</label><input type="text" name="name" id="edit_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label small fw-bold">Category</label><input type="text" name="category" id="edit_cat" class="form-control"></div>
                    <div class="row">
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Cost Price</label><input type="number" name="purchase_price" id="edit_purchase" class="form-control" required></div>
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Sale Price</label><input type="number" name="sale_price" id="edit_sale" class="form-control" required></div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Stock Qty</label><input type="number" name="quantity" id="edit_qty" class="form-control"></div>
                        <div class="col-6 mb-3"><label class="form-label small fw-bold">Min Stock</label><input type="number" name="min_stock" id="edit_min" class="form-control"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="submit" name="update_accessory" class="btn w-100" style="background-color: #0d9488;">Update Changes</button></div>
            </form>
        </div></div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Edit button data transfer to modal
        document.querySelectorAll('.edit-btn').forEach(button => {
            button.onclick = function() {
                document.getElementById('edit_id').value = this.dataset.id;
                document.getElementById('edit_name').value = this.dataset.name;
                document.getElementById('edit_cat').value = this.dataset.cat;
                document.getElementById('edit_purchase').value = this.dataset.purchase;
                document.getElementById('edit_sale').value = this.dataset.sale;
                document.getElementById('edit_qty').value = this.dataset.qty;
                document.getElementById('edit_min').value = this.dataset.min;
            }
        });
    </script>
</body>
</html>
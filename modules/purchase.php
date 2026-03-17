<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

// Add supplier
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_supplier'])) {
    $name = $_POST['name'];
    $phone = $_POST['phone'];
    $email = $_POST['email'];
    $address = $_POST['address'];
    
    $stmt = $pdo->prepare("INSERT INTO suppliers (name, phone, email, address) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$name, $phone, $email, $address])) {
        $success = "Supplier added successfully!";
    } else {
        $error = "Failed to add supplier.";
    }
}

// Purchase mobile
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['purchase_mobile'])) {
    $brand = $_POST['brand'];
    $model = $_POST['model'];
    $storage = $_POST['storage'];
    $color = $_POST['color'];
    $warranty = $_POST['warranty_period'];
    $purchase_price = $_POST['purchase_price'];
    $sale_price = $_POST['sale_price'];
    $supplier_id = $_POST['supplier_id'];
    $purchase_date = $_POST['purchase_date'];
    $quantity = $_POST['quantity'];
    
    $pdo->beginTransaction();
    $success_count = 0;
    $error_messages = [];
    
    try {
        for ($i = 0; $i < $quantity; $i++) {
            $imei1 = $_POST['imei1'][$i] ?? null;
            $imei2 = $_POST['imei2'][$i] ?? null;
            
            // If IMEI is provided, check for duplication
            if (!empty($imei1)) {
                $stmt = $pdo->prepare("SELECT id FROM mobiles WHERE imei1 = ?");
                $stmt->execute([$imei1]);
                
                if ($stmt->fetch()) {
                    $error_messages[] = "IMEI $imei1 already exists!";
                    continue;
                }
            }
            
            $stmt = $pdo->prepare("INSERT INTO mobiles (brand, model, imei1, imei2, storage, color, warranty_period, purchase_price, sale_price, supplier_id, purchase_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            if ($stmt->execute([$brand, $model, $imei1, $imei2, $storage, $color, $warranty, $purchase_price, $sale_price, $supplier_id, $purchase_date])) {
                $success_count++;
            } else {
                $imei_display = $imei1 ? "IMEI: $imei1" : "No IMEI";
                $error_messages[] = "Failed to add mobile ($imei_display)";
            }
        }
        
        $pdo->commit();
        
        if ($success_count > 0) {
            if ($success_count == $quantity) {
                $success = "All $success_count mobiles purchased and added to inventory successfully!";
            } else {
                $success = "$success_count out of $quantity mobiles added successfully!";
                if (!empty($error_messages)) {
                    $error = implode("<br>", $error_messages);
                }
            }
        } else {
            $error = "No mobiles were added. Errors:<br>" . implode("<br>", $error_messages);
        }
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Failed to purchase mobiles: " . $e->getMessage();
    }
}

// Bulk purchase accessories
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_purchase_accessories'])) {
    $supplier_id = $_POST['supplier_id'];
    $items = $_POST['items'];
    
    $pdo->beginTransaction();
    try {
        foreach ($items as $item) {
            if (!empty($item['name']) && $item['quantity'] > 0) {
                // Check if accessory exists
                $stmt = $pdo->prepare("SELECT id, quantity FROM accessories WHERE name = ? AND category = ?");
                $stmt->execute([$item['name'], $item['category']]);
                $existing = $stmt->fetch();
                
                if ($existing) {
                    // Update quantity and price
                    $stmt = $pdo->prepare("UPDATE accessories SET quantity = quantity + ?, purchase_price = ?, sale_price = ? WHERE id = ?");
                    $stmt->execute([$item['quantity'], $item['purchase_price'], $item['sale_price'], $existing['id']]);
                } else {
                    // Insert new accessory
                    $stmt = $pdo->prepare("INSERT INTO accessories (name, category, quantity, purchase_price, sale_price) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$item['name'], $item['category'], $item['quantity'], $item['purchase_price'], $item['sale_price']]);
                }
            }
        }
        $pdo->commit();
        $success = "Accessories purchased and stock updated!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Failed to purchase accessories: " . $e->getMessage();
    }
}

// Fetch suppliers
$suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY name")->fetchAll();

// Fetch recent purchases
$recent_mobiles = $pdo->query("SELECT m.*, s.name as supplier_name FROM mobiles m LEFT JOIN suppliers s ON m.supplier_id = s.id ORDER BY m.created_at DESC LIMIT 10")->fetchAll();
?>
<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Module - <?php echo SITE_NAME; ?></title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
             <?php include '../includes/sidebar.php'; ?> 
            <div class="col-md-10 p-4">
                 <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">Purchase Module</h1>
                    
                </div>
                
                <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <div class="row">
                    <!-- Add Supplier -->
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5>Add New Supplier</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Supplier Name *</label>
                                        <input type="text" class="form-control" name="name" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Phone Number</label>
                                        <input type="text" class="form-control" name="phone">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" class="form-control" name="email">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Address</label>
                                        <textarea class="form-control" name="address" rows="2"></textarea>
                                    </div>
                                    <button type="submit" name="add_supplier" class="btn btn-primary w-100">Add Supplier</button>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Supplier List -->
                        <div class="card">
                            <div class="card-header">
                                <h5>Suppliers List</h5>
                            </div>
                            <div class="card-body">
                                <div class="list-group">
                                    <?php foreach ($suppliers as $supplier): ?>
                                    <div class="list-group-item">
                                        <strong><?php echo $supplier['name']; ?></strong><br>
                                        <small>Phone: <?php echo $supplier['phone'] ?: 'N/A'; ?></small><br>
                                        <small>Email: <?php echo $supplier['email'] ?: 'N/A'; ?></small>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Purchase Mobile -->
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5>Purchase Mobile Phone</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" id="mobilePurchaseForm">
                                    <div class="mb-3">
                                        <label class="form-label">Quantity *</label>
                                        <input type="number" class="form-control" id="mobileQuantity" name="quantity" min="1" value="1" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Brand Name *</label>
                                        <input type="text" class="form-control" name="brand" placeholder="e.g., Samsung, iPhone, etc." required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Model Name *</label>
                                        <input type="text" class="form-control" name="model" required>
                                    </div>
                                    
                                    <!-- IMEI Fields Container -->
                                    <div id="imeiFieldsContainer">
                                        <!-- IMEI fields will be generated here -->
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Storage</label>
                                                <input type="text" class="form-control" name="storage" placeholder="e.g., 128GB">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Color</label>
                                                <input type="text" class="form-control" name="color">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Warranty (months)</label>
                                                <input type="number" class="form-control" name="warranty_period" value="12">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Purchase Date</label>
                                                <input type="date" class="form-control" name="purchase_date" value="<?php echo date('Y-m-d'); ?>">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Purchase Price (<?php echo CURRENCY; ?>) *</label>
                                                <input type="number" class="form-control" name="purchase_price" step="0.01" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Sale Price (<?php echo CURRENCY; ?>) *</label>
                                                <input type="number" class="form-control" name="sale_price" step="0.01" required>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Supplier</label>
                                        <select class="form-select" name="supplier_id">
                                            <option value="">Select Supplier</option>
                                            <?php foreach ($suppliers as $supplier): ?>
                                            <option value="<?php echo $supplier['id']; ?>"><?php echo $supplier['name']; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" name="purchase_mobile" class="btn btn-success w-100">Purchase Mobile(s)</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Bulk Purchase Accessories -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5>Bulk Purchase Accessories</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" id="accessoriesForm">
                                    <div class="mb-3">
                                        <label class="form-label">Supplier</label>
                                        <select class="form-select" name="supplier_id">
                                            <option value="">Select Supplier</option>
                                            <?php foreach ($suppliers as $supplier): ?>
                                            <option value="<?php echo $supplier['id']; ?>"><?php echo $supplier['name']; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div id="accessoriesItems">
                                        <!-- Item 1 -->
                                        <div class="accessory-item border p-3 mb-3">
                                            <h6>Item 1</h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-2">
                                                        <label class="form-label">Name</label>
                                                        <input type="text" class="form-control" name="items[0][name]" placeholder="e.g., USB-C Charger">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="mb-2">
                                                        <label class="form-label">Category</label>
                                                        <select class="form-select" name="items[0][category]">
                                                            <option value="Charger">Charger</option>
                                                            <option value="Handsfree">Handsfree</option>
                                                            <option value="Smart Watches">Smart Watches</option>
                                                            <option value="Covers">Covers</option>
                                                            <option value="Power banks">Power Banks</option>
                                                            <option value="Cables">Cables</option>
                                                            <option value="Screen Guard">Screen Guard</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <div class="mb-2">
                                                        <label class="form-label">Quantity</label>
                                                        <input type="number" class="form-control" name="items[0][quantity]" min="1" value="1">
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="mb-2">
                                                        <label class="form-label">Purchase Price</label>
                                                        <input type="number" class="form-control" name="items[0][purchase_price]" step="0.01">
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="mb-2">
                                                        <label class="form-label">Sale Price</label>
                                                        <input type="number" class="form-control" name="items[0][sale_price]" step="0.01">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addAccessoryItem()">
                                            <i class="bi bi-plus"></i> Add Another Item
                                        </button>
                                    </div>
                                    
                                    <button type="submit" name="bulk_purchase_accessories" class="btn btn-primary w-100">Purchase Accessories</button>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Recent Purchases -->
                        <div class="card mt-4">
                            <div class="card-header">
                                <h5>Recent Purchases</h5>
                            </div>
                            <div class="card-body">
                                <div class="list-group">
                                    <?php foreach ($recent_mobiles as $mobile): ?>
                                    <div class="list-group-item">
                                        <strong><?php echo $mobile['brand'] . ' ' . $mobile['model']; ?></strong><br>
                                        <small>IMEI: <?php echo $mobile['imei1'] ? substr($mobile['imei1'], 0, 8) . '...' : 'Not Provided'; ?></small><br>
                                        <small>Price: <?php echo CURRENCY . number_format($mobile['purchase_price'], 2); ?></small><br>
                                        <small>Supplier: <?php echo $mobile['supplier_name'] ?: 'N/A'; ?></small>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        let accessoryItemCount = 1;
        
        function addAccessoryItem() {
            const container = document.getElementById('accessoriesItems');
            const newItem = document.createElement('div');
            newItem.className = 'accessory-item border p-3 mb-3';
            newItem.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6>Item ${accessoryItemCount + 1}</h6>
                    <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.parentElement.remove()">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-2">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" name="items[${accessoryItemCount}][name]" placeholder="e.g., USB-C Charger">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-2">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="items[${accessoryItemCount}][category]">
                                <option value="Charger">Charger</option>
                                <option value="Handsfree">Handsfree</option>
                                <option value="Covers">Covers</option>
                                <option value="Power banks">Power Banks</option>
                                <option value="Cables">Cables</option>
                                <option value="Screen Guard">Screen Guard</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4">
                        <div class="mb-2">
                            <label class="form-label">Quantity</label>
                            <input type="number" class="form-control" name="items[${accessoryItemCount}][quantity]" min="1" value="1">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-2">
                            <label class="form-label">Purchase Price</label>
                            <input type="number" class="form-control" name="items[${accessoryItemCount}][purchase_price]" step="0.01">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-2">
                            <label class="form-label">Sale Price</label>
                            <input type="number" class="form-control" name="items[${accessoryItemCount}][sale_price]" step="0.01">
                        </div>
                    </div>
                </div>
            `;
            container.appendChild(newItem);
            accessoryItemCount++;
        }
        
        // Mobile purchase quantity functionality
        document.getElementById('mobileQuantity').addEventListener('change', generateImeiFields);
        
        function generateImeiFields() {
            const quantity = parseInt(document.getElementById('mobileQuantity').value);
            const container = document.getElementById('imeiFieldsContainer');
            container.innerHTML = '';
            
            for (let i = 0; i < quantity; i++) {
                const imeiField = document.createElement('div');
                imeiField.className = 'imei-item border p-3 mb-3';
                imeiField.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6>Mobile ${i + 1}</h6>
                        <div class="form-check form-switch">
                            <input class="form-check-input imei-toggle" type="checkbox" id="imeiToggle${i}" checked onclick="toggleImeiFields(${i})">
                            <label class="form-check-label" for="imeiToggle${i}">Add IMEI</label>
                        </div>
                    </div>
                    <div class="imei-fields" id="imeiFields${i}">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">IMEI 1 (15 digits)</label>
                                    <input type="text" class="form-control imei-input" name="imei1[${i}]" pattern="[0-9]{15}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">IMEI 2 (Optional)</label>
                                    <input type="text" class="form-control imei-input" name="imei2[${i}]" pattern="[0-9]{15}">
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                container.appendChild(imeiField);
            }
        }
        
        function toggleImeiFields(index) {
            const toggle = document.getElementById(`imeiToggle${index}`);
            const imeiFields = document.getElementById(`imeiFields${index}`);
            const imeiInputs = imeiFields.querySelectorAll('.imei-input');
            
            if (toggle.checked) {
                imeiFields.style.display = 'block';
                imeiInputs.forEach(input => {
                    input.removeAttribute('disabled');
                });
            } else {
                imeiFields.style.display = 'none';
                imeiInputs.forEach(input => {
                    input.setAttribute('disabled', 'disabled');
                    input.value = '';
                });
            }
        }
        
        // Generate IMEI fields on page load
        document.addEventListener('DOMContentLoaded', function() {
            generateImeiFields();
        });
        
        // Auto-fill IMEI 2 when IMEI 1 is entered
        document.addEventListener('input', function(e) {
            if (e.target.name && e.target.name.startsWith('imei1[')) {
                const index = e.target.name.match(/\[(\d+)\]/)[1];
                const imei1Value = e.target.value;
                const imei2Field = document.querySelector(`input[name="imei2[${index}]"]`);
                
                // If IMEI 1 is exactly 15 digits and IMEI 2 is empty, auto-fill with same value
                if (imei1Value.length === 15 && imei2Field && !imei2Field.value && !imei2Field.disabled) {
                    imei2Field.value = imei1Value;
                }
            }
        });
    </script>
    
</body>
</html>
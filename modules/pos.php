<?php
require_once '../config.php';

// --- LOGIC SECTION ---
if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin() && !isCashier()) {
    echo "Access Denied! Only Admin and Cashier can access POS.";
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sell'])) {
    $pdo->beginTransaction();
    try {
        $invoice_no = generateInvoiceNo();
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? '';
        $payment_mode = $_POST['payment_mode'];
        $payment_status = ($payment_mode == 'credit') ? 'partial' : 'full';
        $advance_amount = isset($_POST['advance_amount']) ? floatval($_POST['advance_amount']) : 0;
        $discount = isset($_POST['discount']) ? floatval($_POST['discount']) : 0;
        
        $grand_total_before_discount = 0;
        $sale_successful = false;

        if (!empty($_POST['cart_items'])) {
            foreach ($_POST['cart_items'] as $item) {
                $item_id = $item['id'];
                $item_type = $item['type'];
                $item_qty = intval($item['qty']);
                $item_price = floatval($item['price']);
                $item_total = $item_price * $item_qty;
                $grand_total_before_discount += $item_total;

                if ($item_type === 'mobile') {
                    $stmt = $pdo->prepare("INSERT INTO sales (invoice_no, mobile_id, quantity, total_amount, discount, payment_mode, payment_status, advance_amount, customer_name, customer_phone, sold_by, imei1_edited, imei2_edited, warranty_edited) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$invoice_no, $item_id, $item_qty, $item_total, 0, $payment_mode, $payment_status, $advance_amount, $customer_name, $customer_phone, $_SESSION['user_id'], $item['imei1'], $item['imei2'], $item['warranty']]);
                    
                    $stmt = $pdo->prepare("UPDATE mobiles SET quantity = quantity - ? WHERE id = ?");
                    $stmt->execute([$item_qty, $item_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO sales (invoice_no, accessory_id, quantity, total_amount, discount, payment_mode, payment_status, advance_amount, customer_name, customer_phone, sold_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$invoice_no, $item_id, $item_qty, $item_total, 0, $payment_mode, $payment_status, $advance_amount, $customer_name, $customer_phone, $_SESSION['user_id']]);
                    
                    $stmt = $pdo->prepare("UPDATE accessories SET quantity = quantity - ? WHERE id = ?");
                    $stmt->execute([$item_qty, $item_id]);
                }
                $sale_successful = true;
            }
        }

        $final_payable = $grand_total_before_discount - $discount;

        if ($sale_successful && $payment_mode == 'credit') {
            $due_amount = $final_payable - $advance_amount;
            if ($due_amount > 0) {
                $stmt = $pdo->prepare("INSERT INTO credits (invoice_no, customer_name, customer_phone, total_amount, paid_amount, due_amount, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$invoice_no, $customer_name, $customer_phone, $final_payable, $advance_amount, $due_amount, 'partial']);
            }
        }

        $pdo->commit();
        $_SESSION['print_invoice'] = $invoice_no;
        header('Location: invoice_print.php?invoice=' . $invoice_no);
        exit();
    } catch (Exception $e) { $pdo->rollBack(); $error = "Sale failed: " . $e->getMessage(); }
}

$search = $_GET['search'] ?? '';
$mobile_where = "quantity > 0";
$mobile_params = [];
$accessory_where = "quantity > 0";
$accessory_params = [];

if (!empty($search)) {
    $search_term = "%$search%";
    $mobile_where .= " AND (brand LIKE ? OR model LIKE ? OR imei1 = ? OR imei2 = ? OR color LIKE ? OR storage LIKE ?)";
    $mobile_params = [$search_term, $search_term, $search, $search, $search_term, $search_term];
    $accessory_where .= " AND (name LIKE ? OR id = ?)"; 
    $accessory_params = [$search_term, $search];
}

$stmt = $pdo->prepare("SELECT * FROM mobiles WHERE $mobile_where ORDER BY brand, model");
$stmt->execute($mobile_params);
$mobiles = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM accessories WHERE $accessory_where ORDER BY name");
$stmt->execute($accessory_params);
$accessories = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS | Professional Cart System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; height: 100vh; overflow: hidden; }
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .pos-wrapper { display: flex; flex: 1; overflow: hidden; }
        .product-section { flex: 1; overflow-y: auto; padding: 20px; }
        .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; }
        .billing-section { width: 480px; background: white; border-left: 1px solid #dee2e6; display: flex; flex-direction: column; box-shadow: -5px 0 15px rgba(0,0,0,0.02); }
        .p-card { background: white; border-radius: 12px; border: 1px solid #eee; padding: 12px; transition: 0.2s; cursor: pointer; position: relative; }
        .p-card:hover { border-color: var(--accent); transform: translateY(-3px); box-shadow: 0 5px 15px rgba(13,148,136,0.1); }
        .img-box { height: 80px; background: #fdfdfd; border-radius: 8px; margin-bottom: 10px; display: flex; align-items: center; justify-content: center; }
        .img-box img { max-height: 90%; max-width: 90%; object-fit: contain; }
        .badge-stock { position: absolute; top: 8px; right: 8px; font-size: 10px; }
        .p-price { font-weight: 800; color: var(--accent); font-size: 1.1rem; }
        .bill-body { flex: 1; overflow-y: auto; padding: 15px; }
        .bill-footer { padding: 15px; background: #fafafa; border-top: 1px solid #eee; }
        .form-label { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #888; margin-bottom: 3px; }
        .total-banner { background: var(--accent); color: white; border-radius: 10px; padding: 7px; text-align: center; margin-bottom: 10px; }
        
        .edit-input { font-size: 11px; padding: 5px; margin-top: 5px; border: 1px solid #ddd; border-radius: 5px; width: 100%; background: #fff; }
        .cart-table { width: 100%; font-size: 12px; }
        .cart-table th { border-bottom: 2px solid #f8f9fa; padding: 8px 5px; color: #888; }
        .cart-table td { padding: 8px 5px; border-bottom: 1px solid #f8f9fa; vertical-align: top; }
        .qty-input { width: 50px; text-align: center; border: 1px solid #ddd; border-radius: 4px; }
        .btn-remove { color: #dc3545; cursor: pointer; }
        .inline-search { margin-bottom: 25px; max-width: 500px; }
        .inline-search .input-group { border-radius: 50px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 2px solid var(--accent); }

        /* New UI Elements for mobile specs */
        .detail-toggle { font-size: 10px; color: var(--accent); cursor: pointer; text-decoration: none; display: inline-block; margin-top: 4px; }
        .detail-toggle:hover { text-decoration: underline; }
        .detail-content { display: none; background: #f9f9f9; padding: 8px; border-radius: 8px; margin-top: 5px; border: 1px dashed #ccc; }
        
        /* Product specs styling */
        .product-specs { font-size: 11px; color: #666; margin: 5px 0; }
        .spec-tag { background: #e9ecef; display: inline-block; padding: 2px 6px; border-radius: 4px; margin-right: 3px; margin-bottom: 3px; font-size: 10px; }
        .battery-tag { background: #d1fae5; color: #065f46; }
        .storage-tag { background: #e6f7ff; color: #0050b3; }
        .color-tag { background: #f3e8ff; color: #6b21a8; }
        
        /* Tooltip for product details */
        .product-tooltip { position: relative; }
        .product-tooltip:hover:after { 
            content: attr(data-tooltip); 
            position: absolute; 
            background: #333; 
            color: white; 
            font-size: 11px; 
            padding: 5px 8px; 
            border-radius: 4px; 
            white-space: nowrap; 
            z-index: 1000; 
            bottom: 100%; 
            left: 0; 
            margin-bottom: 5px; 
        }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase">POINT OF SALE</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="pos-wrapper">
        <div class="product-section">
            <div class="inline-search">
                <form action="" method="GET" id="searchForm">
                    <div class="input-group">
                        <input type="text" name="search" id="productSearch" class="form-control" placeholder="Scan Barcode or Search..." value="<?php echo htmlspecialchars($search); ?>" autofocus autocomplete="off">
                        <button type="submit" style="background:var(--accent); color:white; border:none; padding:0 20px;"><i class="fas fa-search"></i></button>
                    </div>
                </form>
            </div>

            <h6 class="text-muted mb-3 fw-bold"><i class="fas fa-mobile-alt me-2"></i>Mobiles</h6>
            <div class="product-grid mb-5">
                <?php foreach ($mobiles as $mobile): ?>
                <div class="p-card" onclick='addToCart(<?php echo json_encode($mobile); ?>, "mobile")'>
                    <span class="badge bg-warning text-dark badge-stock">Stock: <?php echo $mobile['quantity']; ?></span>
                    <div class="img-box">
                        <img src="../<?php echo $mobile['image']; ?>" onerror="this.src='https://cdn-icons-png.flaticon.com/512/15/15874.png'">
                    </div>
                    <h6 class="mb-1 text-truncate fw-bold" style="font-size:0.9rem;"><?php echo htmlspecialchars($mobile['brand'].' '.$mobile['model']); ?></h6>
                    
                    <!-- NEW: Display Storage, Color, and Battery Health -->
                    <div class="product-specs">
                        <?php if($mobile['storage']): ?>
                            <span class="spec-tag storage-tag"><i class="fas fa-database me-1"></i><?php echo $mobile['storage']; ?></span>
                        <?php endif; ?>
                        <?php if($mobile['color']): ?>
                            <span class="spec-tag color-tag"><i class="fas fa-palette me-1"></i><?php echo $mobile['color']; ?></span>
                        <?php endif; ?>
                        <?php if($mobile['battery_health']): ?>
                            <span class="spec-tag battery-tag"><i class="fas fa-battery-three-quarters me-1"></i><?php echo $mobile['battery_health']; ?>%</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="p-price">Rs. <?php echo number_format($mobile['sale_price']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <h6 class="text-muted mb-3 fw-bold"><i class="fas fa-headphones me-2"></i>Accessories</h6>
            <div class="product-grid">
                <?php foreach ($accessories as $accessory): ?>
                <div class="p-card" onclick='addToCart(<?php echo json_encode($accessory); ?>, "accessory")'>
                    <span class="badge bg-info text-dark badge-stock">Stock: <?php echo $accessory['quantity']; ?></span>
                    <div class="img-box">
                        <img src="../uploads/accessories/<?php echo $accessory['image']; ?>" onerror="this.src='https://cdn-icons-png.flaticon.com/512/3659/3659898.png'">
                    </div>
                    <h6 class="mb-1 text-truncate fw-bold" style="font-size:0.9rem;"><?php echo htmlspecialchars($accessory['name']); ?></h6>
                    <div class="p-price">Rs. <?php echo number_format($accessory['sale_price']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="billing-section">
            <div class="bill-body">
                <h6 class="fw-bold border-bottom pb-2 mb-3"><i class="fas fa-shopping-cart me-2"></i>SHOPPING CART</h6>
                
                <div class="cart-container mb-4" style="min-height: 200px;">
                    <table class="cart-table">
                        <thead>
                            <tr>
                                <th>Item Details</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="cartItems"></tbody>
                    </table>
                </div>

                <div class="customer-info border-top pt-3">
                    <div class="mb-2">
                        <label class="form-label">Customer Name</label>
                        <input type="text" id="customerName" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Customer Phone</label>
                        <input type="text" id="customerPhone" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Discount Amount (Total)</label>
                        <input type="number" id="discountTotal" class="form-control form-control-sm" value="0" oninput="calculateGrandTotal()">
                    </div>
                </div>
            </div>

            <div class="bill-footer">
                <div class="total-banner">
                    <small class="text-uppercase opacity-75">Payable Amount</small>
                    <h2 class="mb-0 fw-bold">Rs. <span id="grandTotal">0</span></h2>
                </div>
                <div class="mb-3">
                    <label class="form-label">Payment Mode</label>
                    <select class="form-select form-select-sm" id="paymentMode" onchange="updatePaymentLabel()">
                        <option value="cash">Cash Payment</option>
                        <option value="card">Card Payment</option>
                        <option value="online">Online Transfer</option>
                        <option value="credit">Credit</option>
                    </select>
                </div>
                <button type="button" onclick="openPaymentModal()" class="btn w-100 py-2 fw-bold text-white" style="background: var(--accent);">
                    PROCESS SALE <i class="fas fa-arrow-right ms-2"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0">
            <div class="modal-body p-4 text-center">
                <h6 class="text-muted text-uppercase mb-1">Final Total</h6>
                <h3 class="fw-bold mb-4" id="modalGrandTotal" style="color:var(--accent)">0</h3>
                <div class="mb-3 text-start">
                    <label class="form-label" id="receivedLabel">Cash Received</label>
                    <input type="number" id="receivedAmount" class="form-control form-control-lg text-center fw-bold border-pink">
                </div>
                <button type="button" onclick="submitCart()" class="btn w-100 py-3 fw-bold text-white" style="background:var(--accent)">
                    CONFIRM & PRINT INVOICE
                </button>
            </div>
        </div>
    </div>
</div>

<form id="submitForm" method="POST" style="display:none;"></form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    let cart = [];

    window.onload = function() {
        document.getElementById('productSearch').focus();
    };

    function addToCart(product, type) {
        const id = product.id;
        const existing = cart.find(item => item.id === id && item.type === type);
        
        if (existing) {
            if (existing.qty < product.quantity) {
                existing.qty++;
            } else {
                alert("Stock limit reached!");
            }
        } else {
            // Create display name with specs for mobile products
            let displayName = type === 'mobile' ? (product.brand + ' ' + product.model) : product.name;
            
            cart.push({
                id: id,
                type: type,
                name: displayName,
                // NEW: Store additional specs for display in cart
                storage: product.storage || '',
                color: product.color || '',
                battery_health: product.battery_health || '',
                price: parseFloat(product.sale_price),
                qty: 1,
                maxStock: parseInt(product.quantity),
                imei1: product.imei1 || '',
                imei2: product.imei2 || '',
                warranty: product.warranty_period ? product.warranty_period + ' Months' : ''
            });
        }
        renderCart();
        document.getElementById('productSearch').value = '';
        document.getElementById('productSearch').focus();
    }

    function toggleDetails(index) {
        const content = document.getElementById(`details-${index}`);
        const link = document.getElementById(`link-${index}`);
        if (content.style.display === "none" || content.style.display === "") {
            content.style.display = "block";
            link.innerHTML = '<i class="fas fa-chevron-up"></i> Hide Details';
        } else {
            content.style.display = "none";
            link.innerHTML = '<i class="fas fa-chevron-down"></i> Edit IMEI/Warranty';
        }
    }

    function updateItemDetail(index, field, value) {
        cart[index][field] = value;
    }

    function renderCart() {
        const container = document.getElementById('cartItems');
        container.innerHTML = '';
        
        if (cart.length === 0) {
            container.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted">Cart is empty</td></tr>';
            calculateGrandTotal();
            return;
        }

        cart.forEach((item, index) => {
            // NEW: Create specs display for mobile items
            let specsDisplay = '';
            if(item.type === 'mobile') {
                specsDisplay = '<div style="font-size:10px; color:#666; margin-top:2px;">';
                if(item.storage) specsDisplay += `<span class="me-2"><i class="fas fa-database me-1"></i>${item.storage}</span>`;
                if(item.color) specsDisplay += `<span class="me-2"><i class="fas fa-palette me-1"></i>${item.color}</span>`;
                if(item.battery_health) specsDisplay += `<span><i class="fas fa-battery-three-quarters me-1"></i>${item.battery_health}%</span>`;
                specsDisplay += '</div>';
            }

            let detailSection = '';
            if(item.type === 'mobile') {
                detailSection = `
                    <a href="javascript:void(0)" id="link-${index}" class="detail-toggle" onclick="toggleDetails(${index})"><i class="fas fa-chevron-down"></i> Edit IMEI/Warranty</a>
                    <div class="detail-content" id="details-${index}">
                        <label class="form-label" style="font-size:9px;">IMEI 1</label>
                        <input type="text" class="edit-input" placeholder="IMEI 1" value="${item.imei1}" onchange="updateItemDetail(${index}, 'imei1', this.value)">
                        <label class="form-label mt-2" style="font-size:9px;">IMEI 2</label>
                        <input type="text" class="edit-input" placeholder="IMEI 2" value="${item.imei2}" onchange="updateItemDetail(${index}, 'imei2', this.value)">
                        <label class="form-label mt-2" style="font-size:9px;">Warranty</label>
                        <input type="text" class="edit-input" placeholder="Warranty" value="${item.warranty}" onchange="updateItemDetail(${index}, 'warranty', this.value)">
                    </div>
                `;
            }

            const row = `
                <tr>
                    <td>
                        <div class="fw-bold text-uppercase">${item.name}</div>
                        ${specsDisplay}
                        ${detailSection}
                    </td>
                    <td class="text-center">
                        <input type="number" class="qty-input" value="${item.qty}" min="1" onchange="updateQty(${index}, this.value)">
                    </td>
                    <td class="text-end fw-bold">Rs. ${(item.price * item.qty).toLocaleString()}</td>
                    <td class="text-end">
                        <i class="fas fa-times-circle btn-remove" onclick="removeFromCart(${index})"></i>
                    </td>
                </tr>
            `;
            container.innerHTML += row;
        });
        calculateGrandTotal();
    }

    function removeFromCart(index) {
        cart.splice(index, 1);
        renderCart();
    }

    function updateQty(index, newQty) {
        newQty = parseInt(newQty);
        if (newQty > cart[index].maxStock) {
            alert("Only " + cart[index].maxStock + " available in stock.");
            newQty = cart[index].maxStock;
        }
        if (newQty < 1) newQty = 1;
        cart[index].qty = newQty;
        renderCart();
    }

    function calculateGrandTotal() {
        let subtotal = 0;
        cart.forEach(item => { subtotal += (item.price * item.qty); });
        const discount = parseFloat(document.getElementById('discountTotal').value) || 0;
        const total = Math.max(0, subtotal - discount);
        document.getElementById('grandTotal').innerText = total.toLocaleString();
        document.getElementById('modalGrandTotal').innerText = 'Rs. ' + total.toLocaleString();
    }

    function updatePaymentLabel() {
        const mode = document.getElementById('paymentMode').value;
        document.getElementById('receivedLabel').innerText = (mode === 'credit') ? 'Advance Received' : 'Cash Received';
    }

    function openPaymentModal() {
        if (cart.length === 0) { alert("Cart is empty!"); return; }
        if (!document.getElementById('customerName').value) { alert("Please enter Customer Name"); return; }
        const totalRaw = document.getElementById('grandTotal').innerText.replace(/,/g, '');
        document.getElementById('receivedAmount').value = totalRaw;
        new bootstrap.Modal(document.getElementById('paymentModal')).show();
    }

    function submitCart() {
        const form = document.getElementById('submitForm');
        form.innerHTML = '';
        form.innerHTML += `<input type="hidden" name="sell" value="1">`;
        form.innerHTML += `<input type="hidden" name="customer_name" value="${document.getElementById('customerName').value}">`;
        form.innerHTML += `<input type="hidden" name="customer_phone" value="${document.getElementById('customerPhone').value}">`;
        form.innerHTML += `<input type="hidden" name="discount" value="${document.getElementById('discountTotal').value}">`;
        form.innerHTML += `<input type="hidden" name="payment_mode" value="${document.getElementById('paymentMode').value}">`;
        form.innerHTML += `<input type="hidden" name="advance_amount" value="${document.getElementById('receivedAmount').value}">`;

        cart.forEach((item, index) => {
            form.innerHTML += `
                <input type="hidden" name="cart_items[${index}][id]" value="${item.id}">
                <input type="hidden" name="cart_items[${index}][type]" value="${item.type}">
                <input type="hidden" name="cart_items[${index}][qty]" value="${item.qty}">
                <input type="hidden" name="cart_items[${index}][price]" value="${item.price}">
                <input type="hidden" name="cart_items[${index}][imei1]" value="${item.imei1}">
                <input type="hidden" name="cart_items[${index}][imei2]" value="${item.imei2}">
                <input type="hidden" name="cart_items[${index}][warranty]" value="${item.warranty}">
            `;
        });
        form.submit();
    }
</script>
</body>
</html>
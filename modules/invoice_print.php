 <?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$invoice_no = $_GET['invoice'] ?? '';

if (empty($invoice_no)) {
    die("Invoice not found!");
}

// FETCH ALL ITEMS - Updated query to get mobile specs
$stmt = $pdo->prepare("SELECT s.*, 
                       m.brand, m.model, m.imei1 as original_imei1, m.imei2 as original_imei2, 
                       m.warranty_period as original_warranty, m.storage, m.color, m.battery_health,
                       a.name as accessory_name,
                       u.full_name as seller_name 
                       FROM sales s 
                       LEFT JOIN mobiles m ON s.mobile_id = m.id 
                       LEFT JOIN accessories a ON s.accessory_id = a.id 
                       LEFT JOIN users u ON s.sold_by = u.id 
                       WHERE s.invoice_no = ?");
$stmt->execute([$invoice_no]);
$all_items = $stmt->fetchAll(); 

if (empty($all_items)) {
    die("Invoice details not found!");
}

$sale = $all_items[0];

// --- UPDATED LOGO FETCHING LOGIC WITH CACHE BUSTING ---
$store_settings = getStoreSettings();
$db_logo = getStoreLogo(); // DB se logo ka name ya path leta hai
$logo_path = '';
$logo_exists = false;
$logo_version = time(); // Cache busting ke liye timestamp

// Check multiple potential paths
$possible_paths = [
    '../' . $db_logo,
    '../assets/logo/' . $db_logo,
    '../assets/' . $db_logo,
    '../uploads/' . $db_logo,
    $db_logo
];

foreach ($possible_paths as $path) {
    if (!empty($db_logo) && file_exists($path) && !is_dir($path)) {
        $logo_path = $path . '?v=' . $logo_version; // Cache busting add kiya
        $logo_exists = true;
        break;
    }
}

// Fallback: Agar upar kuch na mile to assets folder mein koi bhi image dhoonde
if (!$logo_exists) {
    $assets_dir = '../assets/';
    if (is_dir($assets_dir)) {
        $logo_files = glob($assets_dir . "*.{jpg,jpeg,png,gif,svg}", GLOB_BRACE);
        if (!empty($logo_files)) {
            $logo_path = $logo_files[0] . '?v=' . $logo_version; // Cache busting add kiya
            $logo_exists = true;
        }
    }
}
// -----------------------------------

$current_datetime = date('d-m-Y h:i A');

// Display (short) invoice number for printing/WhatsApp
$display_invoice_no = ltrim($invoice_no, '0');
if ($display_invoice_no === '') { $display_invoice_no = $invoice_no; }

// WhatsApp Message Logic - Updated to include specs
$wa_items = "";
$wa_subtotal = 0;
$wa_discount = 0;
foreach ($all_items as $item) {
    $item_name = $item['mobile_id'] ? ($item['brand'] . ' ' . $item['model']) : ($item['accessory_name'] ?: 'Accessory');
    $wa_subtotal += ($item['total_amount'] + $item['discount']);
    $wa_discount += $item['discount'];
    
    if ($item['mobile_id']) {
        $specs = [];
        if ($item['storage']) $specs[] = "Storage:" . $item['storage'];
        if ($item['color']) $specs[] = "Color:" . $item['color'];
        if ($item['battery_health']) $specs[] = "Battery:" . $item['battery_health'] . "%";
        $specs_text = !empty($specs) ? ' (' . implode(', ', $specs) . ')' : '';
        $wa_items .= "• " . $item_name . $specs_text . " (x" . $item['quantity'] . ") - " . number_format($item['total_amount'] + $item['discount'], 2) . "\n";
    } else {
        $wa_items .= "• " . $item_name . " (x" . $item['quantity'] . ") - " . number_format($item['total_amount'] + $item['discount'], 2) . "\n";
    }
}
$wa_grand_total = number_format($wa_subtotal - $wa_discount, 2);

$whatsapp_msg = "*" . htmlspecialchars(STORE_NAME) . "*\n";
$whatsapp_msg .= "" . htmlspecialchars(STORE_ADDRESS) . "\n";
$whatsapp_msg .= "Tel: " . htmlspecialchars(STORE_PHONE) . "\n";
$whatsapp_msg .= "Invoice: #" . $display_invoice_no . "\n";
$whatsapp_msg .= "Customer: " . htmlspecialchars($sale['customer_name'] ?: 'N/A') . "\n";
$whatsapp_msg .= "====================\n";
$whatsapp_msg .= "*Items:*\n" . $wa_items;
$whatsapp_msg .= "====================\n";
$whatsapp_msg .= "*GRAND TOTAL: " . $wa_grand_total . "*\n";
$whatsapp_msg .= "====================\n";
$whatsapp_msg .= "*Terms & Conditions:*\n";
$whatsapp_msg .= "• Please check your items thoroughly at the time of purchase.\n";
$whatsapp_msg .= "• There is no warranty for the LCD, Camera & Face ID.\n";
$whatsapp_msg .= "• Mobiles have only a 'check warranty'. There will be no return or exchange afterward.\n";
$whatsapp_msg .= "• In case of a replacement or return, a 25% deduction will be made.\n";
$whatsapp_msg .= "====================\n";
$whatsapp_msg .= "Thank you for shopping!";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?php echo $invoice_no; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        
        @page { size: 80mm auto; margin: 0; }

        @media print {
            body { 
                font-family: Arial, sans-serif !important; 
                font-size: 13px; 
                padding: 0 !important; 
                margin: 0 !important; 
                background: white !important; 
                width: 80mm !important;
            }
            .no-print { display: none !important; }
            .receipt-container { 
                width: 100% !important; 
                border: none !important; 
                box-shadow: none !important;
                padding: 5mm !important;
            }
        }

        body { font-family: Arial, sans-serif; background: #f0f2f5; padding: 20px; font-weight: 700; }
        
        .receipt-container { 
            width: 80mm; 
            margin: 0 auto; 
            background: white; 
            padding: 15px; 
            border: 1px solid #ddd; 
            box-shadow: none; 
            color: #000 !important;
        }

        .receipt-header { text-align: center; border-bottom: 2px dashed #333; padding-bottom: 10px; margin-bottom: 10px; }
        .shop-logo { max-width: 150px; max-height: 80px; margin-bottom: 8px; object-fit: contain; }
        .shop-name { font-size: 18px; text-transform: uppercase; margin-bottom: 3px; }
        .shop-info { font-size: 12px; line-height: 1.2; }

        .invoice-details { font-size: 12px; margin-bottom: 10px; border-bottom: 1px solid #000; padding-bottom: 5px; }
        
        .receipt-table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 12px; }
        .receipt-table th { border-bottom: 1px solid #333; text-align: left; padding: 3px; }
        .receipt-table td { padding: 4px 3px; vertical-align: top; border-bottom: 1px dotted #ccc; }

        .item-name { font-weight: 700; display: block; }
        .item-meta { font-size: 10px; font-weight: normal; display: block; line-height: 1.4; }
        .item-specs { font-size: 10px; font-weight: normal; display: block; margin-top: 2px; }

        .total-section { border-top: 2px dashed #333; margin-top: 10px; padding-top: 5px; }
        .total-row { display: flex; justify-content: space-between; font-size: 13px; padding: 2px 0; }
        .grand-total { font-size: 16px; border-top: 1px solid #000; margin-top: 5px; padding-top: 5px; }

        .terms-section {
            margin-top: 15px;
            padding: 8px 0;
            border-top: 2px dashed #333;
            border-bottom: 2px dashed #333;
            font-size: 10px;
            line-height: 1.4;
            font-weight: 700;
        }
        .terms-title {
            font-weight: 800;
            text-align: center;
            margin-bottom: 6px;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .terms-list {
            list-style: none;
            padding-left: 0;
            margin-bottom: 0;
        }
        .terms-list li {
            margin-bottom: 4px;
            position: relative;
            padding-left: 15px;
            font-weight: 600;
        }
        .terms-list li:before {
            content: "•";
            position: absolute;
            left: 0;
            color: #000;
            font-weight: 800;
            font-size: 12px;
        }

        .receipt-footer { text-align: center; margin-top: 15px; padding-top: 8px; font-size: 10px; border-top: 1px solid #999; }

        .action-buttons { text-align: center; margin-bottom: 20px; }
        .btn { padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        
        /* Force browser to not cache images */
        img.shop-logo {
            -webkit-user-select: none;
            -khtml-user-select: none;
            -moz-user-select: none;
            -o-user-select: none;
            user-select: none;
        }
    </style>
</head>
<body>

    <div class="action-buttons no-print">
        <button onclick="window.print()" class="btn btn-primary me-2">🖨️ Print</button>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#whatsappModal">📱 WhatsApp</button>
        <a href="pos.php" class="btn btn-secondary ms-2">⬅️ Back</a>
    </div>

    <div class="receipt-container">
        <div class="receipt-header">
            <?php if ($logo_exists): ?>
                <img src="<?php echo $logo_path; ?>" class="shop-logo" alt="Logo" onerror="this.style.display='none'">
            <?php endif; ?>
            <div class="shop-name"><?php echo htmlspecialchars(STORE_NAME); ?></div>
            <div class="shop-info">
                <?php echo nl2br(htmlspecialchars(STORE_ADDRESS)); ?><br>
                Tel: <?php echo htmlspecialchars(STORE_PHONE); ?>
            </div>
        </div>

        <div class="invoice-details">
            <div>
                <span>Invoice: #<?php echo $display_invoice_no; ?></span><br>
                <span>Date: <?php echo $current_datetime; ?></span><br>
                <span>Customer: <?php echo htmlspecialchars($sale['customer_name'] ?: 'Walk-in'); ?></span>
                <?php if(!empty($sale['customer_phone'])): ?>
                <br><span>Phone: <?php echo htmlspecialchars($sale['customer_phone']); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <table class="receipt-table">
            <thead>
                <tr>
                    <th width="60%">Item</th>
                    <th width="15%" class="text-center">Qty</th>
                    <th width="25%" style="text-align:right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $subtotal = 0; $total_discount = 0;
                foreach ($all_items as $item): 
                    $subtotal += ($item['total_amount'] + $item['discount']);
                    $total_discount += $item['discount'];
                    $item_name = $item['mobile_id'] ? ($item['brand'].' '.$item['model']) : ($item['accessory_name'] ?: 'Accessory');
                ?>
                <tr>
                    <td>
                        <span class="item-name"><?php echo htmlspecialchars($item_name); ?></span>
                        
                        <?php if($item['mobile_id']): ?>
                            <!-- Display Storage, Color, and Battery Health - Simple text format -->
                            <?php 
                            $specs = [];
                            if ($item['storage']) $specs[] = 'Storage: ' . htmlspecialchars($item['storage']);
                            if ($item['color']) $specs[] = 'Color: ' . htmlspecialchars($item['color']);
                            if ($item['battery_health']) $specs[] = 'Battery: ' . htmlspecialchars($item['battery_health']) . '%';
                            ?>
                            <?php if (!empty($specs)): ?>
                            <span class="item-specs">
                                <?php echo implode(' | ', $specs); ?>
                            </span>
                            <?php endif; ?>
                            
                            <!-- IMEI Information -->
                            <span class="item-meta">
                                IMEI: <?php echo htmlspecialchars($item['imei1_edited'] ?: $item['original_imei1']); ?>
                                <?php if ($item['imei2_edited'] || $item['original_imei2']): ?>
                                    / <?php echo htmlspecialchars($item['imei2_edited'] ?: $item['original_imei2']); ?>
                                <?php endif; ?>
                                <br>
                                Warranty: <?php echo htmlspecialchars($item['warranty_edited'] ?: ($item['original_warranty'] ? $item['original_warranty'] . ' Months' : 'No')); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?php echo $item['quantity']; ?></td>
                    <td style="text-align:right"><?php echo number_format($item['total_amount'] + $item['discount'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="total-section">
            <div class="total-row">
                <span>Subtotal:</span>
                <span><?php echo number_format($subtotal, 2); ?></span>
            </div>
            <?php if($total_discount > 0): ?>
            <div class="total-row">
                <span>Discount:</span>
                <span>-<?php echo number_format($total_discount, 2); ?></span>
            </div>
            <?php endif; ?>
            <div class="total-row grand-total">
                <span><strong>GRAND TOTAL:</strong></span>
                <span><strong><?php echo number_format($subtotal - $total_discount, 2); ?></strong></span>
            </div>
            <div class="total-row">
                <span>Paid:</span>
                <span><?php echo number_format($sale['advance_amount'], 2); ?></span>
            </div>
            <?php if($sale['payment_mode'] == 'credit'): ?>
            <div class="total-row">
                <span>Balance:</span>
                <span><?php echo number_format(($subtotal - $total_discount) - $sale['advance_amount'], 2); ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Terms and Conditions Section - Black & White, Bold & Clear -->
        <div class="terms-section">
            <div class="terms-title">TERMS & CONDITIONS</div>
            <ul class="terms-list">
                <li>Please check your items thoroughly at the time of purchase.</li>
                <li>There is no warranty for the LCD, Camera & Face ID.</li>
                <li>Mobiles have only a "check warranty". There will be no return or exchange afterward.</li>
                <li>In case of a replacement or return, a 25% deduction will be made.</li>
            </ul>
        </div>

        <div class="receipt-footer">
            <div><?php echo nl2br(htmlspecialchars(RECEIPT_FOOTER)); ?></div>
            <div style="font-weight: bold; margin-top: 5px; font-size: 10px;">Software by NetZonix: 03264374624</div>
        </div>
    </div>

    <div class="modal fade no-print" id="whatsappModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">📱 WhatsApp Invoice</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <div class="input-group">
                            <span class="input-group-text">+92</span>
                            <input type="text" class="form-control" id="waPhone" maxlength="10" value="<?php echo preg_replace('/[^0-9]/', '', substr($sale['customer_phone'] ?? '', -10)); ?>">
                        </div>
                    </div>
                    <div class="p-3 bg-light border rounded" style="white-space: pre-wrap; font-family: sans-serif; font-size: 13px;" id="waPreview"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-success w-100" onclick="sendWhatsApp()">Send WhatsApp</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateWaPreview() {
            var base = `<?php echo addslashes($whatsapp_msg); ?>`;
            $('#waPreview').text(base);
        }
        $('#whatsappModal').on('shown.bs.modal', updateWaPreview);

        function sendWhatsApp() {
            var phone = $('#waPhone').val().trim();
            if(phone.length !== 10) { alert('Enter valid 10 digit number'); return; }
            var msg = $('#waPreview').text();
            window.open("https://api.whatsapp.com/send?phone=92" + phone + "&text=" + encodeURIComponent(msg), '_blank');
        }

        // Additional cache busting on page load
        $(document).ready(function() {
            // Force reload logo if it exists
            $('.shop-logo').each(function() {
                var src = $(this).attr('src');
                if(src && !src.includes('?v=')) {
                    $(this).attr('src', src + '?v=' + new Date().getTime());
                }
            });
        });
    </script>
</body>
</html>
<?php
// print_payment_receipt.php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$ticket_no = $_GET['ticket'] ?? '';

// Fetch repair details
$stmt = $pdo->prepare("SELECT * FROM repairs WHERE ticket_no = ?");
$stmt->execute([$ticket_no]);
$repair = $stmt->fetch();

if (!$repair) {
    die("Repair ticket not found!");
}

// Fetch technician name
$stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
$stmt->execute([$repair['technician_id']]);
$technician = $stmt->fetch();

// Fetch all payments
$stmt = $pdo->prepare("SELECT * FROM repair_payments WHERE ticket_no = ? ORDER BY payment_date");
$stmt->execute([$ticket_no]);
$all_payments = $stmt->fetchAll();

// Calculate totals
$total_paid = 0;
foreach ($all_payments as $payment) {
    $total_paid += $payment['payment_amount'];
}

// Pakistan current date/time
$current_date = date('d-m-Y h:i A'); // Pakistan format: 30-12-2024 03:50 PM

// Get latest payment info
$latest_payment = end($all_payments);

if ($latest_payment) {
    $payment_date = $latest_payment['payment_date'];
    $payment_amount = $latest_payment['payment_amount'];
    $payment_mode = $latest_payment['payment_mode'];
    $payment_type = $latest_payment['payment_type'];
} else {
    $payment_date = $repair['created_at'];
    $payment_amount = $repair['advance_payment'];
    $payment_mode = $repair['advance_payment_mode'] ?? 'cash';
    $payment_type = 'advance';
}

// Calculate balance
$balance = $repair['remaining_amount'];

// Receipt number
$receipt_no = 'PAY-' . date('Ymd') . '-' . str_pad($latest_payment['id'] ?? '000', 4, '0', STR_PAD_LEFT);

// Get store settings
$store_settings = getStoreSettings();

// Get logo path
$logo_path = getStoreLogo();
$logo_exists = false;

// Check different possible paths
$possible_paths = [
    '../' . $logo_path,
    $logo_path,
    str_replace('assets/', '', $logo_path),
    'assets/' . basename($logo_path)
];

foreach ($possible_paths as $path) {
    if (file_exists($path)) {
        $logo_path = $path;
        $logo_exists = true;
        break;
    }
}

// If still not found, try to find any logo in assets folder
if (!$logo_exists) {
    $assets_dir = '../assets/';
    if (is_dir($assets_dir)) {
        $logo_files = glob($assets_dir . '*.{jpg,jpeg,png,gif,svg}', GLOB_BRACE);
        if (!empty($logo_files)) {
            $logo_path = $logo_files[0];
            $logo_exists = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt - <?php echo $repair['ticket_no']; ?></title>
    <style>
        /* Reset and base styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Courier New', Courier, monospace;
        }
        
        body {
            padding: 10px;
            background: white;
            font-size: 9px;
            line-height: 1.1;
        }
        
        /* Main receipt container for thermal printer */
        .receipt-container {
            width: 80mm; /* Standard thermal printer width */
            margin: 0 auto;
            padding: 3px;
            background: white;
        }
        
        /* Header section */
        .header {
            text-align: center;
            margin-bottom: 8px;
            padding-bottom: 5px;
            border-bottom: 1px dashed #000;
        }
        
        .shop-logo {
            max-width: 50px;
            max-height: 50px;
            margin: 0 auto 3px auto;
            display: block;
        }
        
        .shop-name {
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 2px;
            text-transform: uppercase;
        }
        
        .shop-address {
            font-size: 7px;
            margin-bottom: 2px;
            line-height: 1.1;
        }
        
        .shop-contact {
            font-size: 7px;
            margin-bottom: 3px;
            line-height: 1.1;
        }
        
        /* Receipt title */
        .receipt-title {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            margin: 6px 0;
            text-transform: uppercase;
        }
        
        /* Ticket number */
        .ticket-no {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            background: #000;
            color: white;
            padding: 2px;
            margin: 4px 0;
            border-radius: 2px;
        }
        
        /* Receipt number */
        .receipt-no {
            text-align: center;
            font-size: 8px;
            margin-bottom: 4px;
        }
        
        /* Information rows */
        .info-row {
            display: flex;
            justify-content: space-between;
            margin: 3px 0;
            padding-bottom: 2px;
        }
        
        .info-label {
            font-weight: bold;
        }
        
        .info-value {
            text-align: right;
            max-width: 50%;
            word-break: break-word;
        }
        
        /* Dividers */
        .divider {
            height: 1px;
            background: #000;
            margin: 4px 0;
            border: none;
        }
        
        .dashed-divider {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }
        
        /* Payment details box */
        .payment-details {
            background: #f5f5f5;
            border-left: 2px solid #000;
            padding: 4px;
            margin: 6px 0;
        }
        
        .payment-item {
            display: flex;
            justify-content: space-between;
            margin: 3px 0;
        }
        
        .payment-label {
            font-weight: bold;
        }
        
        .payment-value {
            font-weight: bold;
        }
        
        /* Cost styling */
        .cost {
            font-weight: bold;
        }
        
        .cost.paid {
            color: #000;
            font-size: 10px;
        }
        
        .cost.balance {
            color: #000;
        }
        
        /* Section titles */
        .section-title {
            font-size: 9px;
            font-weight: bold;
            margin: 6px 0 4px 0;
            text-align: center;
            background: #f5f5f5;
            padding: 2px;
        }
        
        /* Footer */
        .footer {
            text-align: center;
            margin-top: 12px;
            font-size: 7px;
            border-top: 1px dashed #000;
            padding-top: 4px;
        }
        
        /* Print buttons - only shown on screen */
        .print-actions {
            margin-top: 15px;
            padding: 10px;
            border-top: 2px solid #ddd;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .print-button {
            padding: 8px;
            background: #3498db;
            color: white;
            border: none;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            cursor: pointer;
            text-align: center;
            width: 100%;
        }
        
        .print-button:hover {
            background: #2980b9;
        }
        
        .print-button.close {
            background: #95a5a6;
        }
        
        .print-button.close:hover {
            background: #7f8c8d;
        }
        
        /* Print styles */
        @media print {
            body {
                width: 80mm;
                margin: 0;
                padding: 0;
                background: white;
                font-size: 9px;
                line-height: 1.1;
            }
            
            .receipt-container {
                width: 100%;
                padding: 2px;
                margin: 0;
            }
            
            /* Hide print buttons when printing */
            .print-actions {
                display: none !important;
            }
            
            /* Ensure no page breaks */
            .receipt-container {
                page-break-inside: avoid;
                break-inside: avoid;
            }
            
            /* Thermal printer specific */
            @page {
                margin: 0;
                size: 80mm auto;
            }
            
            /* Force black and white */
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                color: black !important;
                background: white !important;
            }
            
            /* Make sure all text is visible */
            * {
                color: black !important;
            }
        }
        
        /* Screen only styles */
        @media screen {
            body {
                background: #f5f5f5;
                display: flex;
                justify-content: center;
                align-items: flex-start;
                min-height: 100vh;
                padding: 20px;
            }
            
            .receipt-container {
                background: white;
                box-shadow: 0 0 10px rgba(0,0,0,0.1);
                border-radius: 5px;
                max-width: 400px;
            }
            
            .print-actions {
                display: flex;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <!-- Header with Logo -->
        <div class="header">
            <?php if ($logo_exists): ?>
            <img src="<?php echo $logo_path; ?>" class="shop-logo" alt="Store Logo" 
                 onerror="this.onerror=null; this.style.display='none';">
            <?php endif; ?>
            
            <div class="shop-name"><?php echo htmlspecialchars(STORE_NAME); ?></div>
            
            <?php if (!empty(STORE_ADDRESS)): ?>
            <div class="shop-address">
                <?php echo nl2br(htmlspecialchars(STORE_ADDRESS)); ?>
            </div>
            <?php endif; ?>
            
            <div class="shop-contact">
                <?php if (!empty(STORE_PHONE)): ?>
                Phone: <?php echo htmlspecialchars(STORE_PHONE); ?><br>
                <?php endif; ?>
                
                <?php if (!empty(STORE_EMAIL)): ?>
                Email: <?php echo htmlspecialchars(STORE_EMAIL); ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Receipt Info -->
        <div class="receipt-no">
            Payment Receipt #: <?php echo $receipt_no; ?>
        </div>
        
        <!-- Receipt Title -->
        <div class="receipt-title">PAYMENT RECEIPT</div>
        
        <!-- Basic Info -->
        <div class="info-row">
            <div class="info-label">Receipt Date:</div>
            <div class="info-value"><?php echo $current_date; ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Issued By:</div>
            <div class="info-value"><?php echo $technician['username'] ?? 'N/A'; ?></div>
        </div>
        
        <hr class="divider">
        
        <!-- Ticket Info -->
        <div class="ticket-no">TICKET #: <?php echo $repair['ticket_no']; ?></div>
        
        <!-- Customer Info -->
        <div class="info-row">
            <div class="info-label">Customer:</div>
            <div class="info-value"><?php echo htmlspecialchars($repair['customer_name']); ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Phone:</div>
            <div class="info-value"><?php echo $repair['customer_phone']; ?></div>
        </div>
        
        <!-- Device Info -->
        <div class="info-row">
            <div class="info-label">Device:</div>
            <div class="info-value"><?php echo htmlspecialchars($repair['device_brand'] . ' ' . $repair['device_model']); ?></div>
        </div>
        
        <hr class="divider">
        
        <!-- Payment Details Section -->
        <div class="section-title">PAYMENT DETAILS</div>
        
        <div class="payment-details">
            <div class="payment-item">
                <div class="payment-label">Payment Date:</div>
                <div class="payment-value"><?php echo date('d-m-Y h:i A', strtotime($payment_date)); ?></div>
            </div>
            
            <div class="payment-item">
                <div class="payment-label">Payment Type:</div>
                <div class="payment-value"><?php echo strtoupper($payment_type); ?></div>
            </div>
            
            <div class="payment-item">
                <div class="payment-label">Payment Mode:</div>
                <div class="payment-value"><?php echo strtoupper($payment_mode); ?></div>
            </div>
            
            <div class="payment-item">
                <div class="payment-label">Amount Paid:</div>
                <div class="payment-value cost paid"><?php echo CURRENCY_SYMBOL . number_format($payment_amount, 2); ?></div>
            </div>
        </div>
        
        <!-- Summary Section -->
        <div class="section-title">PAYMENT SUMMARY</div>
        
        <!-- Total Paid -->
        <div class="info-row">
            <div class="info-label">Total Paid:</div>
            <div class="info-value cost"><?php echo CURRENCY_SYMBOL . number_format($total_paid, 2); ?></div>
        </div>
        
        <!-- Final/Estimated Cost -->
        <div class="info-row">
            <div class="info-label"><?php echo $repair['final_cost'] > 0 ? 'Final Cost:' : 'Estimated Cost:'; ?></div>
            <div class="info-value cost"><?php echo CURRENCY_SYMBOL . number_format($repair['final_cost'] > 0 ? $repair['final_cost'] : $repair['estimated_cost'], 2); ?></div>
        </div>
        
        <!-- Balance -->
        <div class="info-row">
            <div class="info-label">Remaining Balance:</div>
            <div class="info-value cost balance"><?php echo CURRENCY_SYMBOL . number_format($balance, 2); ?></div>
        </div>
        
        <!-- Status -->
        <div class="info-row">
            <div class="info-label">Status:</div>
            <div class="info-value">
                <?php if ($balance <= 0): ?>
                    <strong style="color: #000;">FULLY PAID</strong>
                <?php else: ?>
                    <strong style="color: #000;">PARTIAL PAYMENT</strong>
                <?php endif; ?>
            </div>
        </div>
        
        <hr class="dashed-divider">
        
        <!-- Repair Summary -->
        <div class="section-title">REPAIR INFO</div>
        
        <div class="info-row">
            <div class="info-label">Problem:</div>
            <div class="info-value"><?php echo substr(htmlspecialchars($repair['problem_description']), 0, 30) . (strlen($repair['problem_description']) > 30 ? '...' : ''); ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Expected By:</div>
            <div class="info-value"><?php echo date('d-m-Y', strtotime($repair['expected_completion_date'])); ?></div>
        </div>
        
        <?php if ($repair['completed_date']): ?>
        <div class="info-row">
            <div class="info-label">Completed:</div>
            <div class="info-value"><?php echo date('d-m-Y h:i A', strtotime($repair['completed_date'])); ?></div>
        </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="footer">
            <?php if (!empty(RECEIPT_FOOTER)): ?>
            <p style="margin-top: 6px; font-weight: bold; font-style: italic;">
                <?php echo nl2br(htmlspecialchars(RECEIPT_FOOTER)); ?>
            </p>
            <?php else: ?>
            <p style="margin-top: 8px; font-weight: bold;">THANK YOU FOR YOUR PAYMENT</p>
            <?php endif; ?>
            
            <p>Printed: <?php echo date('d-m-Y h:i A'); ?></p>
            <p><?php echo htmlspecialchars(STORE_NAME); ?> - Repair Service</p>
        </div>
        
        <!-- Print Actions (Only shown on screen) -->
        <div class="print-actions">
            <button class="print-button" onclick="window.print();">
                🖨️ PRINT PAYMENT RECEIPT
            </button>
            <button class="print-button close" onclick="window.close();">
                ✕ CLOSE WINDOW
            </button>
        </div>
    </div>
    
    <script>
        // Debug function to check logo
        function checkLogo() {
            const logo = document.querySelector('.shop-logo');
            if (logo) {
                console.log('Logo src:', logo.src);
                logo.onerror = function() {
                    console.log('Logo failed to load');
                    this.style.display = 'none';
                };
                logo.onload = function() {
                    console.log('Logo loaded successfully');
                };
            }
        }
        
        // Check logo on load
        window.addEventListener('load', function() {
            checkLogo();
        });
        
        // Close on escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                window.close();
            }
        });
    </script>
</body>
</html>
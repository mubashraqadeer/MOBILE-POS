<?php
// print_repair_receipt.php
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

// Fetch all payments for this repair
$stmt = $pdo->prepare("SELECT * FROM repair_payments WHERE ticket_no = ? ORDER BY payment_date");
$stmt->execute([$ticket_no]);
$payments = $stmt->fetchAll();

// Calculate total paid
$total_paid = 0;
foreach ($payments as $payment) {
    $total_paid += $payment['payment_amount'];
}

// Calculate balance
$balance = 0;
if ($repair['final_cost'] > 0) {
    $balance = $repair['final_cost'] - $total_paid;
} else {
    $balance = $repair['estimated_cost'] - $total_paid;
}

// Pakistan current date/time
$current_date = date('d-m-Y h:i A'); // Pakistan format: 30-12-2024 03:50 PM

// Receipt number
$receipt_no = 'REP-' . date('Ymd') . '-' . str_pad($repair['id'] ?? '000', 4, '0', STR_PAD_LEFT);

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
    <title>Repair Receipt - <?php echo $repair['ticket_no']; ?></title>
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
            margin-bottom: 5px;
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
          
            color: black;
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
            
            margin: 6px 0;
        }
        
        /* Problem description */
        .problem-description {
            margin: 6px 0;
            padding: 4px;
           
            border-left: 2px solid #000;
            font-size: 7px;
            line-height: 1.2;
        }
        
        /* Cost styling */
        .cost {
            font-weight: bold;
        }
        
        .cost.estimated {
            color: #000;
        }
        
        .cost.final {
            color: #000;
        }
        
        .cost.advance {
            color: #000;
        }
        
        .cost.paid {
            color: #000;
        }
        
        .cost.balance {
            color: #000;
        }
        
        /* Payment rows */
        .payment-row {
            display: flex;
            justify-content: space-between;
            margin: 2px 0;
            font-size: 7px;
        }
        
        /* Section titles */
        .section-title {
            font-size: 9px;
            font-weight: bold;
            margin: 6px 0 4px 0;
            text-align: center;
           
            padding: 2px;
        }
        
        /* Footer */
        .footer {
            text-align: center;
            margin-top: 12px;
            font-size: 7px;
            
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
            Receipt #: <?php echo $receipt_no; ?>
        </div>
        
        <!-- Receipt Title -->
        <div class="receipt-title">REPAIR RECEIPT</div>
        
        <!-- Basic Info -->
        <div class="info-row">
            <div class="info-label">Print Date:</div>
            <div class="info-value"><?php echo $current_date; ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Received By:</div>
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
        
        <?php if (!empty($repair['imei'])): ?>
        <div class="info-row">
            <div class="info-label">IMEI:</div>
            <div class="info-value"><?php echo $repair['imei']; ?></div>
        </div>
        <?php endif; ?>
        
        <!-- Problem Description -->
        <div class="section-title">PROBLEM</div>
        <div class="problem-description">
            <?php echo nl2br(htmlspecialchars($repair['problem_description'])); ?>
        </div>
        
        <hr class="divider">
        
        <!-- Cost Section -->
        <div class="section-title">COST DETAILS</div>
        
        <!-- Estimated Cost -->
        <div class="info-row">
            <div class="info-label">Estimated:</div>
            <div class="info-value cost estimated"><?php echo CURRENCY_SYMBOL . number_format($repair['estimated_cost'], 2); ?></div>
        </div>
        
        <!-- Final Cost (if set) -->
        <?php if ($repair['final_cost'] > 0): ?>
        <div class="info-row">
            <div class="info-label">Final Cost:</div>
            <div class="info-value cost final"><?php echo CURRENCY_SYMBOL . number_format($repair['final_cost'], 2); ?></div>
        </div>
        <?php endif; ?>
        
        <hr class="dashed-divider">
        
        <!-- Payment Section -->
        <div class="section-title">PAYMENTS</div>
        
        <?php if (!empty($payments)): ?>
        <?php foreach ($payments as $payment): ?>
        <div class="payment-row">
            <div>
                <?php echo strtoupper($payment['payment_type']); ?> 
                (<?php echo date('d-m-Y', strtotime($payment['payment_date'])); ?>)
            </div>
            <div class="cost"><?php echo CURRENCY_SYMBOL . number_format($payment['payment_amount'], 2); ?></div>
        </div>
        <?php endforeach; ?>
        
        <!-- Payment Summary -->
        <div class="info-row">
            <div class="info-label">Total Paid:</div>
            <div class="info-value cost paid"><?php echo CURRENCY_SYMBOL . number_format($total_paid, 2); ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Balance Due:</div>
            <div class="info-value cost balance"><?php echo CURRENCY_SYMBOL . number_format($balance, 2); ?></div>
        </div>
        
        <?php else: ?>
        <!-- No payments made yet -->
        <div class="info-row">
            <div class="info-label">Advance:</div>
            <div class="info-value cost advance"><?php echo CURRENCY_SYMBOL . number_format($repair['advance_payment'], 2); ?></div>
        </div>
        
        <div class="info-row">
            <div class="info-label">Due:</div>
            <div class="info-value cost balance"><?php echo CURRENCY_SYMBOL . number_format($repair['remaining_amount'], 2); ?></div>
        </div>
        <?php endif; ?>
        
        
        <!-- Footer -->
            <div class="footer" style="text-align:center; font-size:9px;">
                <div>Software provided by NetZonix IT services</div>
                <div>03264374624</div>
                
            </div>
           <!-- Print Actions (Only shown on screen) -->
        <div class="print-actions">
            <button class="print-button" onclick="window.print();">
                🖨️ PRINT REPAIR RECEIPT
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
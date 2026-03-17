<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

$return_id = $_GET['return_id'] ?? '';

if (empty($return_id)) {
    die("<div style='text-align:center; padding:20px;'>
        <h3>Error: Return ID is required</h3>
        <p>Please provide a valid return ID</p>
        <button onclick='window.history.back()'>Go Back</button>
        </div>");
}

// Fetch return data
try {
    // First, try to fetch from returns table if exists
    $returns_table_exists = false;
    try {
        $pdo->query("SELECT 1 FROM returns LIMIT 1");
        $returns_table_exists = true;
    } catch (Exception $e) {
        // Table doesn't exist
    }
    
    if ($returns_table_exists) {
        $stmt = $pdo->prepare("SELECT r.*, 
                              m.brand, m.model, m.imei1 as returned_imei,
                              em.brand as exchange_brand, em.model as exchange_model, em.imei1 as exchange_imei,
                              u.full_name as processed_by_name
                              FROM returns r
                              LEFT JOIN mobiles m ON r.mobile_id = m.id
                              LEFT JOIN mobiles em ON r.exchange_mobile_id = em.id
                              LEFT JOIN users u ON r.processed_by = u.id
                              WHERE r.return_id = ?");
        $stmt->execute([$return_id]);
        $return = $stmt->fetch();
    } else {
        // Fallback: search in sales table for return/exchange transactions
        $return = null;
        
        // Try to find by return ID
        $stmt = $pdo->prepare("SELECT s.*, 
                              m.brand, m.model, m.imei1,
                              u.full_name as processed_by_name,
                              '' as exchange_brand, '' as exchange_model, '' as exchange_imei
                              FROM sales s
                              LEFT JOIN mobiles m ON s.mobile_id = m.id
                              LEFT JOIN users u ON s.sold_by = u.id
                              WHERE s.invoice_no = ? 
                              AND (s.description LIKE '%Return%' OR s.description LIKE '%Exchange%' 
                                   OR s.invoice_no LIKE 'RET-%' OR s.invoice_no LIKE 'EXCH-%')");
        $stmt->execute([$return_id]);
        $return = $stmt->fetch();
        
        if (!$return) {
            // Try to find original sale and assume it's a return
            $original_invoice = str_replace(['RET-', 'EXCH-'], '', $return_id);
            $stmt = $pdo->prepare("SELECT s.*, 
                                  m.brand, m.model, m.imei1,
                                  u.full_name as processed_by_name,
                                  '' as exchange_brand, '' as exchange_model, '' as exchange_imei
                                  FROM sales s
                                  LEFT JOIN mobiles m ON s.mobile_id = m.id
                                  LEFT JOIN users u ON s.sold_by = u.id
                                  WHERE s.invoice_no = ?");
            $stmt->execute([$original_invoice]);
            $sale = $stmt->fetch();
            
            if ($sale) {
                $return = $sale;
                $return['action'] = strpos($return_id, 'EXCH-') !== false ? 'exchange' : 'refund';
                $return['return_type'] = 'other';
                $return['reason'] = 'Not specified';
                $return['customer_name'] = $sale['customer_name'] ?? 'Unknown';
                $return['customer_phone'] = $sale['customer_phone'] ?? '';
                $return['refund_amount'] = abs($sale['total_amount']);
            }
        }
    }
    
    if (!$return) {
        die("<div style='text-align:center; padding:20px;'>
            <h3>Error: Return record not found</h3>
            <p>Return ID: $return_id</p>
            <button onclick='window.history.back()'>Go Back</button>
            </div>");
    }
    
} catch (Exception $e) {
    die("<div style='text-align:center; padding:20px;'>
        <h3>Database Error</h3>
        <p>" . htmlspecialchars($e->getMessage()) . "</p>
        <button onclick='window.history.back()'>Go Back</button>
        </div>");
}

// Determine action type
$action = $return['action'] ?? 
    (strpos($return_id, 'EXCH-') !== false ? 'exchange' : 
    (($return['total_amount'] ?? 0) < 0 ? 'refund' : 'sale'));

// FIXED: Time format with AM/PM
function formatDateTime($date_string) {
    if (empty($date_string) || $date_string == '0000-00-00 00:00:00') {
        return date('d/m/Y h:i A'); // Current time with AM/PM
    }
    
    $timestamp = strtotime($date_string);
    if ($timestamp === false) {
        return date('d/m/Y h:i A'); // Fallback to current time
    }
    
    // Format: Day/Month/Year Hour:Minute AM/PM
    return date('d/m/Y h:i A', $timestamp);
}

// Use the new format function
$return_date = isset($return['return_date']) ? formatDateTime($return['return_date']) : 
              (isset($return['sale_date']) ? formatDateTime($return['sale_date']) : 
              formatDateTime(date('Y-m-d H:i:s')));

// Get store settings
$store_settings = getStoreSettings();

// Get currency symbol
$currency_symbol = trim(CURRENCY_SYMBOL);

// Get refund amount with proper parsing
function extractValidAmount($amount) {
    if ($amount === null || $amount === '') {
        return 0;
    }
    
    $amount_str = (string) $amount;
    
    // Remove any non-numeric characters except decimal point and commas
    $cleaned = preg_replace('/[^0-9.,]/', '', $amount_str);
    
    // If string contains comma but no dot, treat comma as decimal separator
    if (strpos($cleaned, ',') !== false && strpos($cleaned, '.') === false) {
        $cleaned = str_replace(',', '.', $cleaned);
    }
    
    // Remove all commas for proper parsing
    $cleaned = str_replace(',', '', $cleaned);
    
    // Convert to float
    $float_amount = (float) $cleaned;
    
    return $float_amount;
}

// Get refund amount
$refund_amount = 0;
if (isset($return['refund_amount']) && $return['refund_amount'] !== null) {
    $refund_amount = extractValidAmount($return['refund_amount']);
} elseif (isset($return['total_amount']) && $return['total_amount'] !== null) {
    $refund_amount = abs(extractValidAmount($return['total_amount']));
}

// Get exchange value
$exchange_value = 0;
if (isset($return['total_amount']) && $return['total_amount'] !== null) {
    $exchange_value = abs(extractValidAmount($return['total_amount']));
}

// Format amounts with proper Pakistani format
function formatAmount($amount) {
    $amount = (float) $amount;
    return number_format($amount, 2, '.', ',');
}

// Format amounts
$formatted_refund = formatAmount($refund_amount);
$formatted_exchange = formatAmount($exchange_value);

// Get logo path
$logo_path = getStoreLogo();
$logo_exists = false;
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
<html lang="hi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Return Slip - <?php echo $return_id; ?></title>
    <style>
        /* Thermal Printer Friendly Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            margin: 0;
            padding: 0;
            background-color: white;
            width: 80mm;
            max-width: 80mm;
            margin: 0 auto;
        }
        
        .slip-container {
            width: 100%;
            padding: 5px;
            background-color: white;
        }
        
        .header {
            text-align: center;
            margin-bottom: 10px;
            padding-bottom: 10px;
           
        }
        
        .company-logo {
            max-width: 70px;
            max-height: 70px;
            margin: 0 auto 5px auto;
            display: block;
        }
        
        .company-name {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 2px;
            text-transform: uppercase;
        }
        
        .store-info {
            font-size: 10px;
            line-height: 1.2;
        }
        
        .store-info div {
            margin-bottom: 1px;
        }
        
        .title {
            font-size: 13px;
            text-align: center;
            margin: 10px 0;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5px 0;
           
           
        }
        
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
            font-size: 11px;
        }
        
        .details-table th {
            background-color: #f0f0f0;
            padding: 4px 5px;
            text-align: left;
            font-weight: bold;
            border-bottom: 1px solid #000;
        }
        
        .details-table td {
            padding: 3px 5px;
            border-bottom: 1px dotted #ccc;
        }
        
        .amount-cell {
            font-weight: bold;
            font-size: 12px;
        }
        
        .refund-amount {
            color: #000;
        }
        
        .exchange-info {
            color: #000;
        }
        
        .divider {
           
            margin: 5px 0;
        }
        
        .double-divider {
            border-top: 2px solid #000;
            margin: 8px 0;
        }
        
        .text-center {
            text-align: center;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-left {
            text-align: left;
        }
        
        .bold {
            font-weight: bold;
        }
        
        .underline {
            border-bottom: 1px solid #000;
            padding-bottom: 2px;
        }
        
        .footer {
            margin-top: 15px;
            text-align: center;
            font-size: 9px;
            padding-top: 10px;
           
        }
        
        .print-controls {
            text-align: center;
            margin: 10px 0;
            padding: 10px 0;
            border-top: 1px solid #ddd;
        }
        
        .btn {
            padding: 8px 15px;
            margin: 5px;
            border: 1px solid #000;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
            font-family: 'Courier New', monospace;
            min-width: 100px;
            transition: all 0.3s;
        }
        
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        
        .btn-print {
            background-color: #000;
            color: white;
        }
        
        .btn-print:hover {
            background-color: #333;
            color: white;
        }
        
        .btn-close {
            background-color: #f8f9fa;
            color: #333;
            border-color: #ccc;
        }
        
        .btn-close:hover {
            background-color: #e9ecef;
        }
        
        .status-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            margin-left: 5px;
        }
        
        .badge-refund {
            background-color: #000;
            color: white;
        }
        
        .badge-exchange {
            background-color: #555;
            color: white;
        }
        
        /* Print styles */
        @media print {
            body {
                width: 80mm;
                margin: 0;
                padding: 0;
                font-size: 11px;
            }
            
            .slip-container {
                padding: 0;
                margin: 0;
            }
            
            .print-controls,
            .no-print {
                display: none !important;
            }
            
            @page {
                margin: 0;
                size: 80mm auto;
            }
            
            a[href]:after {
                content: none !important;
            }
        }
        
        /* Mobile responsive */
        @media (max-width: 100mm) {
            body {
                width: 100%;
                padding: 5px;
            }
            
            .slip-container {
                padding: 5px;
            }
            
            .print-controls {
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .btn {
                flex: 1;
                min-width: 80px;
                margin: 3px;
                padding: 6px 10px;
            }
        }
    </style>
</head>
<body>
    <div class="slip-container">
        <!-- Store Header with Logo -->
        <div class="header">
            <?php if ($logo_exists): ?>
            <div class="logo-container">
                <img src="<?php echo $logo_path; ?>" class="company-logo" alt="Store Logo" 
                     onerror="this.onerror=null; this.style.display='none';">
            </div>
            <?php endif; ?>
            
            <div class="company-name"><?php echo htmlspecialchars(STORE_NAME); ?></div>
            
            <?php if (!empty(STORE_ADDRESS)): ?>
            <div class="store-info"><?php echo nl2br(htmlspecialchars(STORE_ADDRESS)); ?></div>
            <?php endif; ?>
            
            <?php if (!empty(STORE_PHONE)): ?>
            <div class="store-info">Tel: <?php echo htmlspecialchars(STORE_PHONE); ?></div>
            <?php endif; ?>
            
            <?php if (!empty(STORE_EMAIL)): ?>
            <div class="store-info">Email: <?php echo htmlspecialchars(STORE_EMAIL); ?></div>
            <?php endif; ?>
            
            <?php if (!empty(STORE_GST)): ?>
            <div class="store-info">GST: <?php echo htmlspecialchars(STORE_GST); ?></div>
            <?php endif; ?>
        </div>
        
        <div class="title">
            RETURN/EXCHANGE SLIP
        </div>
        
        <!-- Slip Details -->
        <table class="details-table">
            <tr>
                <td><strong>Return ID:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return_id); ?></td>
            </tr>
            <tr>
                <td><strong>Date/Time:</strong></td>
                <td class="text-right"><?php echo $return_date; ?></td>
            </tr>
            <tr>
                <td><strong>Type:</strong></td>
                <td class="text-right">
                    <?php echo strtoupper($action); ?>
                    <span class="status-badge <?php echo $action == 'refund' ? 'badge-refund' : 'badge-exchange'; ?>">
                        <?php echo strtoupper($action); ?>
                    </span>
                </td>
            </tr>
        </table>
        
        <!-- Original Invoice -->
        <table class="details-table">
            <tr>
                <td><strong>Original Invoice:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['original_invoice_no'] ?? $return['invoice_no'] ?? 'N/A'); ?></td>
            </tr>
            <tr>
                <td><strong>Processed By:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['processed_by_name'] ?? 'Staff'); ?></td>
            </tr>
        </table>
        
      
        
        <!-- Returned Item -->
        <div class="text-center bold underline">RETURNED ITEM</div>
        <table class="details-table">
            <tr>
                <td><strong>Brand/Model:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars(($return['brand'] ?? 'N/A') . ' ' . ($return['model'] ?? '')); ?></td>
            </tr>
            <tr>
                <td><strong>IMEI:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['imei1'] ?? $return['returned_imei'] ?? 'N/A'); ?></td>
            </tr>
            <tr>
                <td><strong>Reason:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['reason'] ?? 'Not specified'); ?></td>
            </tr>
        </table>
        
        <?php if ($action == 'refund'): ?>
        <!-- Refund Details -->
        <div class="text-center bold underline">REFUND DETAILS</div>
        <table class="details-table">
            <tr>
                <td><strong>Refund Amount:</strong></td>
                <td class="text-right amount-cell refund-amount">
                    <?php echo  ' ' . $formatted_refund; ?>
                </td>
            </tr>
            <tr>
                <td><strong>Payment Mode:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['payment_mode'] ?? 'Cash'); ?></td>
            </tr>
        </table>
        
        <?php elseif ($action == 'exchange'): ?>
        <!-- Exchange Details -->
        <div class="text-center bold underline">EXCHANGE DETAILS</div>
        <table class="details-table">
            <tr>
                <td><strong>Exchanged With:</strong></td>
                <td class="text-right">
                    <?php 
                    $exchange_item = '';
                    if (!empty($return['exchange_brand']) || !empty($return['exchange_model'])) {
                        $exchange_item = htmlspecialchars(($return['exchange_brand'] ?? '') . ' ' . ($return['exchange_model'] ?? ''));
                    }
                    echo !empty($exchange_item) ? $exchange_item : 'New Mobile';
                    ?>
                </td>
            </tr>
            <tr>
                <td><strong>IMEI:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['exchange_imei'] ?? 'N/A'); ?></td>
            </tr>
            <tr>
                <td><strong>Value:</strong></td>
                <td class="text-right amount-cell exchange-info">
                    <?php echo $currency_symbol . ' ' . $formatted_exchange; ?>
                </td>
            </tr>
        </table>
        <?php endif; ?>
        
        
        <!-- Customer Information -->
        <div class="text-center bold underline">CUSTOMER INFO</div>
        <table class="details-table">
            <tr>
                <td><strong>Name:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['customer_name'] ?? 'Unknown'); ?></td>
            </tr>
            <tr>
                <td><strong>Phone:</strong></td>
                <td class="text-right"><?php echo htmlspecialchars($return['customer_phone'] ?? 'N/A'); ?></td>
            </tr>
        </table>
        
        <!-- Receipt Footer from Settings -->
         <div class="footer" style="text-align:center; font-size:9px;">
                <div>Software provided by NetZonix IT services</div>
                <div>03264374624</div>
                
            </div>
    </div>
    
    <!-- Print Controls (Only shown on screen, not in print) -->
    <div class="print-controls no-print">
        <button onclick="showPrintPreview()" class="btn btn-print">
            <i class="fas fa-print"></i> Print Slip
        </button>
        
        <button onclick="safeCloseWindow()" class="btn btn-close">
            <i class="fas fa-times"></i> Close Window
        </button>
    </div>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
    <script>
        // Show print preview
        function showPrintPreview() {
            if (confirm('Do you want to print this return slip?')) {
                // First hide the controls for print
                document.querySelector('.print-controls').style.display = 'none';
                
                // Trigger print
                window.print();
                
                // Restore controls after print
                setTimeout(() => {
                    document.querySelector('.print-controls').style.display = 'flex';
                }, 500);
            }
        }
        
        // Safe window close function
        function safeCloseWindow() {
            // Check if this is a popup window
            if (window.opener && !window.opener.closed) {
                // This is a popup from returns.php
                if (confirm('Close this slip window?')) {
                    window.close();
                }
            } else {
                // This is opened directly in a tab
                if (confirm('Return to main page?')) {
                    window.location.href = 'returns.php';
                }
            }
        }
        
        // Auto print when page loads with autoprint parameter
        window.addEventListener('load', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const autoprint = urlParams.get('autoprint');
            
            if (autoprint === '1') {
                // Auto print after 1.5 second delay
                setTimeout(function() {
                    window.print();
                }, 1500);
            }
        });
        
        // Handle print completion - DON'T automatically close
        window.addEventListener('afterprint', function(event) {
            // Just show a message, don't close window
            console.log('Print completed successfully');
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+P for print
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                showPrintPreview();
            }
            // Escape key to close window safely
            if (e.key === 'Escape') {
                safeCloseWindow();
            }
        });
        
        // Initialize FontAwesome icons if needed
        if (!window.FontAwesome) {
            console.log('FontAwesome loaded successfully');
        }
    </script>
</body>
</html>
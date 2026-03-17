<?php
session_start();

   //DATABASE CONNECTION

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'mobile_pos');

date_default_timezone_set('Asia/Karachi');

define('SITE_NAME', 'Mobile Shop POS');
define('CURRENCY', 'PKR ');  // Currency symbol
// Create database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET NAMES utf8mb4");
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}


//STORE SETTINGS

function getStoreSettings() {
    global $pdo;
    static $store_settings = null;
    
    if ($store_settings === null) {
        try {
            $stmt = $pdo->query("SELECT * FROM store_settings LIMIT 1");
            $store_settings = $stmt->fetch();
            if (!$store_settings) {
                $default_logo = file_exists('assets/logo.png') ? 'assets/logo.png' : 'assets/default_logo.png';
                
                $stmt = $pdo->prepare("INSERT INTO store_settings 
                    (store_name, store_address, contact_number, email, gst_number, currency_symbol, receipt_footer, store_logo) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    'Mobile Shop POS',
                    '123 Main Street, City, Country',
                    '+92 300 1234567',
                    '',
                    '',
                    'PKR ',
                    'Thank you for your business! Visit again.',
                    $default_logo
                ]);
                $stmt = $pdo->query("SELECT * FROM store_settings LIMIT 1");
                $store_settings = $stmt->fetch();
            }
            
        } catch (Exception $e) {
            $store_settings = [
                'store_name' => 'Mobile Shop POS',
                'store_address' => '123 Main Street, City, Country',
                'contact_number' => '+92 300 1234567',
                'email' => '',
                'gst_number' => '',
                'currency_symbol' => 'PKR ',
                'receipt_footer' => 'Thank you for your business! Visit again.',
                'store_logo' => 'assets/logo.png'
            ];
        }
    }
    
    return $store_settings;
}

$store_settings = getStoreSettings();
define('STORE_NAME', $store_settings['store_name'] ?? 'Mobile Shop POS');
define('STORE_ADDRESS', $store_settings['store_address'] ?? '123 Main Street, City, Country');
define('STORE_PHONE', $store_settings['contact_number'] ?? '+92 300 1234567');
define('STORE_EMAIL', $store_settings['email'] ?? '');
define('STORE_GST', $store_settings['gst_number'] ?? '');
define('CURRENCY_SYMBOL', $store_settings['currency_symbol'] ?? 'PKR ');
define('RECEIPT_FOOTER', $store_settings['receipt_footer'] ?? 'Thank you for your business! Visit again.');
define('STORE_LOGO', $store_settings['store_logo'] ?? 'assets/logo.png');

// For backward compatibility
define('SHOP_ADDRESS', STORE_ADDRESS);
define('SHOP_PHONE', STORE_PHONE);

/* =====================
   ERROR REPORTING (DEV)
===================== */
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =====================
   ROLE-BASED ACCESS CONTROL
===================== */

// Define role permissions WITH ACTUAL FILE NAMES
$role_permissions = [
    'admin' => [
        'dashboard', 'products', 'accessories', 'inventory',
        'purchase', 'pos', 'returns', 'repair', 
        'reports', 'expenses', 'settings', 'logout'
    ],
    'cashier' => [
        'dashboard', 'pos', 'logout'
    ],
    'technician' => [
        'dashboard', 'repair', 'logout'
    ]
];

/* =====================
   HELPER FUNCTIONS
===================== */

/**
 * Initialize user session after login
 */
function initUserSession($user) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['logged_in'] = true;
    $_SESSION['login_time'] = time();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Check if user has access to a specific page (using ACTUAL file names)
 */
function hasAccess($page) {
    global $role_permissions;
    
    if (!isset($_SESSION['role'])) {
        return false;
    }
    
    $role = $_SESSION['role'];
    
    if (!isset($role_permissions[$role])) {
        return false;
    }
    
    return in_array($page, $role_permissions[$role]);
}

/**
 * Redirect if user doesn't have access
 */
function requireAccess($page) {
    if (!hasAccess($page)) {
        $_SESSION['error'] = "You don't have permission to access this page!";
        header('Location: ../dashboard.php');
        exit();
    }
}

/**
 * Check if user is admin
 */
function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'admin';
}

/**
 * Check if user is cashier
 */
function isCashier() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'cashier';
}

/**
 * Check if user is technician
 */
function isTechnician() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'technician';
}


    

function generateInvoiceNo() {
    $date_part = date('ym');
    $random_part = rand(10000, 99999);
    return $date_part . $random_part;
}

function formatDate($date, $format = 'd-m-Y') {
    return date($format, strtotime($date));
}

/**
 * Format currency with store's currency symbol
 */
function formatCurrency($amount) {
    return (defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'PKR ') . number_format($amount, 2);
}

/**
 * Get store logo path
 */
function getStoreLogo() {
    $logo = defined('STORE_LOGO') ? STORE_LOGO : 'assets/logo.png';
    return file_exists($logo) ? $logo : 'assets/default_logo.png';
}

/**
 * Get receipt header HTML
 */
function getReceiptHeader() {
    $html = '<div style="text-align: center; margin-bottom: 20px;">';
    
    // Logo
    $logo_path = getStoreLogo();
    if (file_exists($logo_path)) {
        $html .= '<img src="' . $logo_path . '" style="max-width: 100px; max-height: 100px; margin-bottom: 10px;">';
    }
    
    // Store name
    $html .= '<h2 style="margin: 5px 0; font-size: 24px; font-weight: bold;">' . STORE_NAME . '</h2>';
    
    // Store address
    if (STORE_ADDRESS) {
        $html .= '<p style="margin: 3px 0; font-size: 14px;">' . nl2br(STORE_ADDRESS) . '</p>';
    }
    
    // Store phone
    if (STORE_PHONE) {
        $html .= '<p style="margin: 3px 0; font-size: 14px;">Phone: ' . STORE_PHONE . '</p>';
    }
    
    // Store email
    if (STORE_EMAIL) {
        $html .= '<p style="margin: 3px 0; font-size: 14px;">Email: ' . STORE_EMAIL . '</p>';
    }
    
    // GST number
    if (STORE_GST) {
        $html .= '<p style="margin: 3px 0; font-size: 14px;">GST: ' . STORE_GST . '</p>';
    }
    
    $html .= '</div>';
    return $html;
}

/**
 * Get receipt footer HTML
 */
function getReceiptFooter() {
    if (!defined('RECEIPT_FOOTER') || empty(RECEIPT_FOOTER)) {
        return '';
    }
    
    return '<div style="text-align: center; margin-top: 30px; padding-top: 10px; border-top: 1px dashed #ccc; font-style: italic; font-size: 12px;">
        ' . nl2br(RECEIPT_FOOTER) . '
    </div>';
}

/**
 * Sanitize input
 */
function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}


function validatePhone($phone) {
    return preg_match('/^[0-9]{10}$/', $phone);
}

/**
 * Check session timeout (30 minutes)
 */
function checkSessionTimeout() {
    $timeout = 1800; // 30 minutes in seconds
    
    if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > $timeout)) {
        session_unset();
        session_destroy();
        header('Location: index.php?timeout=1');
        exit();
    }
    
    $_SESSION['LAST_ACTIVITY'] = time();
}

// Call session timeout check
checkSessionTimeout();

// CSRF token for security
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Auto-require login for all pages except login
$excluded_pages = ['index.php', 'logout.php'];
$current_page = basename($_SERVER['PHP_SELF']);

if (!in_array($current_page, $excluded_pages) && !isLoggedIn()) {
    header('Location: index.php');
    exit();
}

?>
<?php
// auth.php - Authentication and Authorization Functions
// This file should be included AFTER config.php

/**
 * Check if user is logged in (alias for isLoggedIn from config.php)
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ../index.php');
        exit();
    }
}

/**
 * Check if user has specific role
 */
function requireRole($requiredRole) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== $requiredRole) {
        $_SESSION['error'] = "You don't have permission to access this page!";
        header('Location: ../dashboard.php');
        exit();
    }
}

/**
 * Check if user is admin
 */
function requireAdmin() {
    if (!isAdmin()) {
        $_SESSION['error'] = "You don't have permission to access this page!";
        header('Location: ../dashboard.php');
        exit();
    }
}

/**
 * Check if user is cashier
 */
function requireCashier() {
    if (!isCashier() && !isAdmin()) {
        $_SESSION['error'] = "You don't have permission to access this page!";
        header('Location: ../dashboard.php');
        exit();
    }
}

/**
 * Check if user is technician
 */
function requireTechnician() {
    if (!isTechnician() && !isAdmin()) {
        $_SESSION['error'] = "You don't have permission to access this page!";
        header('Location: ./dashboard.php');
        exit();
    }
}

/**
 * Check if user has access to specific page (alias for hasAccess from config.php)
 */
function canAccess($page) {
    return hasAccess($page);
}

/**
 * Get current user info
 */
function getCurrentUser() {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

/**
 * Log user activity
 */
function logActivity($action, $details = '') {
    global $pdo;
    
    // Check if activity_logs table exists
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        // Silently fail if table doesn't exist
        error_log("Activity log error: " . $e->getMessage());
    }
}

/**
 * Create activity logs table (run once)
 */
function createActivityLogsTable() {
    global $pdo;
    
    $sql = "CREATE TABLE IF NOT EXISTS activity_logs (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT,
        action VARCHAR(255) NOT NULL,
        details TEXT,
        ip_address VARCHAR(45),
        user_agent TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    )";
    
    try {
        $pdo->exec($sql);
    } catch (Exception $e) {
        error_log("Create activity logs table error: " . $e->getMessage());
    }
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $type, $message) {
    $_SESSION[$type] = $message;
    header("Location: $url");
    exit();
}

/**
 * CSRF token generation and validation
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Secure input sanitization (alias for sanitize from config.php)
 */
function sanitizeInput($input) {
    return sanitize($input);
}

/**
 * Check session timeout (30 minutes) - Already in config.php
 */
function checkSessionTimeout() {
    // This function is already in config.php
    // Call config.php's checkSessionTimeout if needed
}

/**
 * Initialize user session (alias for initUserSession from config.php)
 */
function initUserSession($user) {
    // Call the function from config.php
    \initUserSession($user);
}

/**
 * Destroy user session
 */
function destroyUserSession() {
    if (isset($_SESSION['user_id'])) {
        logActivity('logout', 'User logged out');
    }
    
    session_unset();
    session_destroy();
}

/**
 * Get user permissions
 */
function getUserPermissions() {
    $role = $_SESSION['role'] ?? '';
    
    $permissions = [
        'admin' => [
            'view_dashboard' => true,
            'manage_products' => true,
            'manage_accessories' => true,
            'manage_inventory' => true,
            'manage_purchases' => true,
            'make_sales' => true,
            'process_returns' => true,
            'manage_repairs' => true,
            'view_reports' => true,
            'manage_expenses' => true,
            'manage_users' => true,
            'manage_settings' => true,
            'delete_records' => true,
            'edit_all_sales' => true,
            'apply_discounts' => true,
            'view_all_sales' => true
        ],
        'cashier' => [
            'view_dashboard' => true,
            'view_products' => true,
            'view_accessories' => true,
            'view_inventory' => true,
            'make_sales' => true,
            'process_returns' => true,
            'view_own_sales' => true,
            'print_invoices' => true,
            'view_customers' => true,
            'apply_discounts' => false,
            'view_all_sales' => false
        ],
        'technician' => [
            'view_dashboard' => true,
            'view_repairs' => true,
            'update_repair_status' => true,
            'view_repair_history' => true,
            'add_repair_notes' => true,
            'create_repair_tickets' => true,
            'collect_payments' => true,
            'delete_repairs' => false,
            'view_all_repairs' => false
        ]
    ];
    
    return $permissions[$role] ?? [];
}

/**
 * Check specific permission
 */
function hasPermission($permission) {
    $permissions = getUserPermissions();
    return $permissions[$permission] ?? false;
}

/**
 * Get menu items for current user
 */
function getUserMenu() {
    return getMenuItems();
}

/**
 * Check if user can perform action on module
 */
function canPerform($module, $action = 'view') {
    $role = $_SESSION['role'] ?? '';
    
    // Define action permissions per role per module
    $permissionMatrix = [
        'admin' => [
            'products' => ['view', 'create', 'edit', 'delete', 'manage'],
            'accessories' => ['view', 'create', 'edit', 'delete', 'manage'],
            'inventory' => ['view', 'create', 'edit', 'delete', 'manage'],
            'pos' => ['view', 'create', 'edit', 'delete', 'process'],
            'repair' => ['view', 'create', 'edit', 'delete', 'manage'],
            'reports' => ['view', 'generate', 'export', 'print'],
            'settings' => ['view', 'edit', 'manage']
        ],
        'cashier' => [
            'products' => ['view'],
            'accessories' => ['view'],
            'inventory' => ['view'],
            'pos' => ['view', 'create', 'process'],
            'repair' => [], // No access
            'reports' => [], // No access
            'settings' => [] // No access
        ],
        'technician' => [
            'products' => [], // No access
            'accessories' => [], // No access
            'inventory' => [], // No access
            'pos' => [], // No access
            'repair' => ['view', 'create', 'edit', 'update'],
            'reports' => [], // No access
            'settings' => [] // No access
        ]
    ];
    
    if ($role === 'admin') {
        return true; // Admin can do everything
    }
    
    return in_array($action, $permissionMatrix[$role][$module] ?? []);
}

/**
 * Get role display name
 */
function getRoleDisplayName($role) {
    $roleNames = [
        'admin' => 'Administrator',
        'cashier' => 'Cashier',
        'technician' => 'Technician'
    ];
    
    return $roleNames[$role] ?? ucfirst($role);
}

/**
 * Format user info for display
 */
function formatUserInfo() {
    if (!isset($_SESSION['user_id'])) {
        return 'Guest';
    }
    
    $fullName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User';
    $role = $_SESSION['role'] ?? 'User';
    
    return $fullName . ' (' . getRoleDisplayName($role) . ')';
}
?>
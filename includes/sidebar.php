<?php
// includes/sidebar.php
$current_page = basename($_SERVER['PHP_SELF']);
$is_in_modules = strpos($_SERVER['PHP_SELF'], '/modules/') !== false;
$dashboard_link = $is_in_modules ? '../dashboard.php' : 'dashboard.php';
$modules_prefix = $is_in_modules ? '' : 'modules/';
?>

<style>
    :root {
        --sidebar-bg: #212529;
        --sidebar-hover: #2d3238;
        --accent-color: #d63384; 
    }

    .sidebar {
        width: 260px;
        height: 100vh;
        position: fixed;
        top: 0;
        left: 0;
        background-color: var(--sidebar-bg);
        color: white;
        z-index: 1000;
        display: flex;
        flex-direction: column; /* Header top par aur links center mein rahein */
        box-shadow: 2px 0 10px rgba(0,0,0,0.2);
    }

    /* Fixed Header */
    .sidebar-header {
        padding: 20px 15px;
        background: #1a1d20;
        color: white;
        font-weight: 800; 
        text-transform: uppercase;
        letter-spacing: 1px;
        display: flex;
        align-items: center;
        border-bottom: 1px solid #2d3238;
        font-size: 1rem;
        flex-shrink: 0;
    }

    .sidebar-header i {
        color: var(--accent-color);
        margin-right: 12px;
        font-size: 1.2rem;
    }

    /* Scrollable Menu Area */
    .sidebar-menu {
        flex-grow: 1;
        overflow-y: auto; /* Yahan scroll enable hoga agar links zyada hon */
        padding: 10px 0 80px 0; /* Bottom padding for user section */
    }

    /* Custom Scrollbar for Sidebar */
    .sidebar-menu::-webkit-scrollbar {
        width: 5px;
    }
    .sidebar-menu::-webkit-scrollbar-thumb {
        background: #444;
        border-radius: 10px;
    }

    .sidebar a {
        color: #ced4da;
        text-decoration: none;
        display: block;
        padding: 12px 20px;
        transition: 0.3s;
        border-left: 4px solid transparent;
        font-size: 0.95rem;
    }

    .sidebar a i {
        width: 30px;
        font-size: 1.1rem;
        margin-right: 12px;
        text-align: center;
    }

    /* Colorful Icons */
    .ico-dash { color: #3498db; }
    .ico-mob  { color: #f1c40f; }
    .ico-acc  { color: #9b59b6; }
    .ico-inv  { color: #2ecc71; }
    .ico-pur  { color: #e67e22; }
    .ico-pos  { color: #e74c3c; }
    .ico-crd  { color: #1abc9c; }
    .ico-rem  { color: #ff9f43; }
    .ico-ret  { color: #eb4d4b; }
    .ico-rep  { color: #95afc0; }
    .ico-rpt  { color: #55efc4; }
    .ico-exp  { color: #ff7675; }
    .ico-set  { color: #feca57; }

    .sidebar a:hover {
        background: var(--sidebar-hover);
        color: white;
    }

    .sidebar a.active {
        background: #2d3238;
        color: white;
        border-left: 4px solid var(--accent-color);
        font-weight: 600;
    }

    /* User Section at bottom */
    .user-section-sidebar {
        padding: 15px;
        background: #1a1d20;
        border-top: 1px solid #2d3238;
        flex-shrink: 0;
    }
</style>

<div class="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-mobile-alt"></i> <b>MOBILE SHOP POS</b>
    </div>
    
    <div class="sidebar-menu">
        <a href="<?php echo $dashboard_link; ?>" class="<?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
            <i class="fas fa-th-large ico-dash"></i> Dashboard
        </a>
        
        <?php if (isAdmin()): ?>
        <a href="<?php echo $modules_prefix; ?>products.php" class="<?php echo $current_page == 'products.php' ? 'active' : ''; ?>">
            <i class="fas fa-mobile-alt ico-mob"></i> Mobile Management
        </a>
        <a href="<?php echo $modules_prefix; ?>accessories.php" class="<?php echo $current_page == 'accessories.php' ? 'active' : ''; ?>">
            <i class="fas fa-headphones ico-acc"></i> Accessories
        </a>
        <a href="<?php echo $modules_prefix; ?>inventory.php" class="<?php echo $current_page == 'inventory.php' ? 'active' : ''; ?>">
            <i class="fas fa-boxes ico-inv"></i> Inventory
        </a>
        <!-- <a href="<?php echo $modules_prefix; ?>purchase.php" class="<?php echo $current_page == 'purchase.php' ? 'active' : ''; ?>">
            <i class="fas fa-shopping-cart ico-pur"></i> Purchase
        </a> -->
        <?php endif; ?>
        
        <?php if (isAdmin() || isCashier()): ?>
        <a href="<?php echo $modules_prefix; ?>pos.php" class="<?php echo $current_page == 'pos.php' ? 'active' : ''; ?>">
            <i class="fas fa-cash-register ico-pos"></i> POS Terminal
        </a>
        <a href="<?php echo $modules_prefix; ?>credits.php" class="<?php echo $current_page == 'credits.php' ? 'active' : ''; ?>">
            <i class="fas fa-hand-holding-usd ico-crd"></i> Credit Management
        </a>
        <a href="<?php echo $modules_prefix; ?>reminders.php" class="<?php echo $current_page == 'reminders.php' ? 'active' : ''; ?>">
            <i class="fas fa-bell ico-rem"></i> Due Reminders
        </a>
        <?php endif; ?>
        
        <?php if (isAdmin()): ?>
        <a href="<?php echo $modules_prefix; ?>returns.php" class="<?php echo $current_page == 'returns.php' ? 'active' : ''; ?>">
            <i class="fas fa-undo ico-ret"></i> Returns
        </a>
        <?php endif; ?>
        
        <?php if (isAdmin() || isTechnician()): ?>
        <a href="<?php echo $modules_prefix; ?>repair.php" class="<?php echo $current_page == 'repair.php' ? 'active' : ''; ?>">
            <i class="fas fa-tools ico-rep"></i> Repair Module
        </a>
        <?php endif; ?>
        
        <?php if (isAdmin()): ?>
        <a href="<?php echo $modules_prefix; ?>reports.php" class="<?php echo $current_page == 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-line ico-rpt"></i> Reports
        </a>
        <a href="<?php echo $modules_prefix; ?>expenses.php" class="<?php echo $current_page == 'expenses.php' ? 'active' : ''; ?>">
            <i class="fas fa-file-invoice-dollar ico-exp"></i> Expenses
        </a>
        <a href="<?php echo $modules_prefix; ?>settings.php" class="<?php echo $current_page == 'settings.php' ? 'active' : ''; ?>">
            <i class="fas fa-cog ico-set"></i> Settings
        </a>
        <?php endif; ?>
    </div>

    <div class="user-section-sidebar">
        <div class="fw-bold text-white"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
        <div class="text-muted" style="font-size: 0.7rem;"><?php echo strtoupper($_SESSION['role']); ?></div>
    </div>
</div>
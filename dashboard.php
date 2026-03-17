<?php
require 'config.php';
if (!isLoggedIn()) { header('Location: index.php'); exit(); }

$today = date('Y-m-d');
$user_id = $_SESSION['user_id'];
$logout_link = 'logout.php'; // Path depends on file location

// ... (Baaki logic wahi rahega jo aapne diya tha) ...
// Initialize variables for stats
$today_sales = 0; $total_mobiles = 0; $accessories_stock = 0; $pending_repairs = 0;

if (isAdmin()) {
    $stmt = $pdo->prepare("SELECT SUM(total_amount) as today_sales FROM sales WHERE DATE(sale_date) = ?");
    $stmt->execute([$today]);
    $today_sales = $stmt->fetchColumn() ?: 0;

    $stmt = $pdo->query("SELECT COUNT(*) FROM mobiles WHERE status = 'available'");
    $total_mobiles = $stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM accessories WHERE quantity > 0");
    $accessories_stock = $stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM repairs WHERE status IN ('pending', 'in_progress')");
    $pending_repairs = $stmt->fetchColumn();
}
// ... (Continue other role logic) ...
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        
        /* Layout Adjustments */
        .main-wrapper { margin-left: 240px; } /* Same as sidebar width */
        
        /* Top Navbar */
        .top-navbar {
            background: #0d9488;
            color: white;
            padding: 17px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 999;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }

        .top-navbar h5 { margin-left: 40px; font-weight: 600; text-transform: uppercase; font-size: 1.2rem; font-weight: bold; }
        
        .navbar-icons { display: flex; align-items: center; gap: 20px; }
        .navbar-icons a { color: white; text-decoration: none; font-size: 1.1rem; }
        .navbar-icons .date-display { font-size: 0.85rem; background: rgba(0,0,0,0.1); padding: 4px 10px; border-radius: 4px; }

        /* Stats Cards */
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            border-left: 5px solid;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            height: 130%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-left: 10px;
        }
        .stat-card.blue { border-left-color: #4e73df; }
        .stat-card.green { border-left-color: #1cc88a; }
        .stat-card.yellow { border-left-color: #f6c23e; }
        .stat-card.info { border-left-color: #36b9cc; }

        .stat-title { font-size: 0.75rem; font-weight: bold; color: #858796; text-transform: uppercase; }
        .stat-value { font-size: 1.25rem; font-weight: bold; color: #5a5c69; }
        .stat-icon { font-size: 2rem; color: #dddfeb; }

        .btn-action { border-radius: 4px; font-weight: 500; padding: 10px 20px; font-size: 0.85rem; margin-left: 10px; }
    </style>
</head>
<body>

    <?php include_once 'includes/sidebar.php'; ?>

    <div class="main-wrapper">
        <div class="top-navbar">
            <h5>Dashboard</h5>
            <div class="navbar-icons">
                <span class="date-display"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
              
                <a href="<?php echo $logout_link; ?>" title="Logout"><i class="fas fa-power-off text-white"></i></a>
            </div>
        </div>

        <div class="p-4">
            <div class="row g-3">
                <?php if (isAdmin() || isCashier()): ?>
                <div class="col-md-3">
                    <div class="stat-card blue">
                        <div>
                            <div class="stat-title">Today's Sales</div>
                            <div class="stat-value">Rs. <?php echo number_format($today_sales, 2); ?></div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isAdmin()): ?>
                <div class="col-md-3">
                    <div class="stat-card green">
                        <div>
                            <div class="stat-title">Mobiles in Stock</div>
                            <div class="stat-value"><?php echo $total_mobiles; ?></div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-mobile-alt"></i></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isAdmin()): ?>
                <div class="col-md-3">
                    <div class="stat-card yellow">
                        <div>
                            <div class="stat-title">Accessories</div>
                            <div class="stat-value"><?php echo $accessories_stock; ?></div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-headphones"></i></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (isAdmin() || isTechnician()): ?>
                <div class="col-md-3">
                    <div class="stat-card info">
                        <div>
                            <div class="stat-title">Pending Repairs</div>
                            <div class="stat-value"><?php echo $pending_repairs; ?></div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-tools"></i></div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="mt-5">
                <h6 class="text-muted fw-bold mb-3 ms-3">QUICK ACTIONS</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (isAdmin() || isCashier()): ?>
                        <a href="modules/pos.php" class="btn btn-primary btn-action"><i class="fas fa-plus me-2"></i>New Sale</a>
                    <?php endif; ?>
                    
                    <?php if (isAdmin()): ?>
                        <a href="modules/products.php" class="btn btn-secondary btn-action"><i class="fas fa-mobile-alt me-2"></i>Add Mobile</a>
                      
                    <?php endif; ?>
                    
                    <?php if (isAdmin() || isTechnician()): ?>
                        <a href="modules/repair.php" class="btn btn-warning btn-action"><i class="fas fa-wrench me-2"></i>New Repair</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
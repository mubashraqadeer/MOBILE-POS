<?php
require_once '../config.php';

if (!isLoggedIn() || !isAdmin()) {
    header('Location: ../dashboard.php');
    exit();
}

// --- 1. SHOP SETTINGS UPDATE LOGIC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_store_settings'])) {
    $store_name = $_POST['store_name'];
    $store_address = $_POST['store_address'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $gst_number = $_POST['gst_number'];
    $currency_symbol = $_POST['currency_symbol'];
    $receipt_footer = $_POST['receipt_footer'];

    $logo_path = $_POST['existing_logo']; 
    if (isset($_FILES['store_logo']) && $_FILES['store_logo']['error'] == 0) {
        $target_dir = "../assets/logo/";
        if (!is_dir($target_dir)) { mkdir($target_dir, 0777, true); }
        
        $file_ext = pathinfo($_FILES["store_logo"]["name"], PATHINFO_EXTENSION);
        $new_file_name = "logo_" . time() . "." . $file_ext;
        $target_file = $target_dir . $new_file_name;
        
        $allowed = ['jpg', 'jpeg', 'png', 'svg', 'webp'];
        if (in_array(strtolower($file_ext), $allowed)) {
            if (move_uploaded_file($_FILES["store_logo"]["tmp_name"], $target_file)) {
                $logo_path = "assets/logo/" . $new_file_name;
                if (!empty($_POST['existing_logo']) && file_exists("../" . $_POST['existing_logo'])) {
                    unlink("../" . $_POST['existing_logo']);
                }
            }
        }
    }

    $check = $pdo->query("SELECT id FROM store_settings LIMIT 1")->fetch();
    if ($check) {
        $stmt = $pdo->prepare("UPDATE store_settings SET store_name=?, store_address=?, contact_number=?, email=?, gst_number=?, currency_symbol=?, receipt_footer=?, store_logo=? WHERE id=?");
        $stmt->execute([$store_name, $store_address, $contact_number, $email, $gst_number, $currency_symbol, $receipt_footer, $logo_path, $check['id']]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO store_settings (store_name, store_address, contact_number, email, gst_number, currency_symbol, receipt_footer, store_logo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$store_name, $store_address, $contact_number, $email, $gst_number, $currency_symbol, $receipt_footer, $logo_path]);
    }
    $success = "Store settings updated successfully!";
}

// --- 2. USER LOGICS (ADD & UPDATE) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Add User
    if (isset($_POST['add_user'])) {
        $username = $_POST['username'];
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $role = $_POST['role'];
        $full_name = $_POST['full_name'];
        
        $stmt = $pdo->prepare("INSERT INTO users (username, password, role, full_name) VALUES (?, ?, ?, ?)");
        if ($stmt->execute([$username, $password, $role, $full_name])) {
            $success = "User added successfully!";
        }
    }
    
    // Edit User
    if (isset($_POST['edit_user'])) {
        $user_id = $_POST['user_id'];
        $full_name = $_POST['full_name'];
        $role = $_POST['role'];
        $username = $_POST['username'];

        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET full_name=?, role=?, username=?, password=? WHERE id=?");
            $stmt->execute([$full_name, $role, $username, $password, $user_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET full_name=?, role=?, username=? WHERE id=?");
            $stmt->execute([$full_name, $role, $username, $user_id]);
        }
        $success = "User updated successfully!";
    }
}

// Delete User
if (isset($_GET['delete_user']) && $_GET['delete_user'] != $_SESSION['user_id']) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$_GET['delete_user']]);
    $success = "User deleted successfully!";
}

$users = $pdo->query("SELECT * FROM users ORDER BY id DESC")->fetchAll();
$store = $pdo->query("SELECT * FROM store_settings LIMIT 1")->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | <?php echo $store['store_name'] ?? 'Mobile POS'; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow: hidden; height: 100vh; }
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 10px 25px; flex-shrink: 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 25px; flex-grow: 1; overflow-y: auto; }
        .nav-pills-custom .nav-link { color: #64748b; font-weight: 600; border-radius: 8px; margin-right: 10px; border: 1px solid transparent; }
        .nav-pills-custom .nav-link.active { background: white; color: var(--accent); border-color: #e2e8f0; }
        .card-custom { background: white; border-radius: 12px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .form-label { font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase; }
        .logo-preview-container { text-align: center; border: 2px dashed #ddd; padding: 15px; border-radius: 12px; background: #fafafa; }
        .logo-preview-container img { max-height: 100px; max-width: 100%; object-fit: contain; margin-bottom: 10px; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase"><i class="fas fa-cog me-2"></i> Settings & Control</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <a href="../logout.php" class="text-white ms-2"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        <?php if(isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-1"></i> <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <ul class="nav nav-pills nav-pills-custom mb-4">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#shop-tab"><i class="fas fa-store me-2"></i>Store Settings</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#user-tab"><i class="fas fa-users-cog me-2"></i>Users</button></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="shop-tab">
                <div class="card-custom">
                    <div class="card-body p-4">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="existing_logo" value="<?php echo $store['store_logo'] ?? ''; ?>">
                            <div class="row g-4">
                                <div class="col-md-3">
                                    <label class="form-label">Store Logo</label>
                                    <div class="logo-preview-container">
                                        <?php $logo_src = !empty($store['store_logo']) ? '../' . $store['store_logo'] : 'https://via.placeholder.com/150?text=No+Logo'; ?>
                                        <img src="<?php echo $logo_src; ?>" id="imgPreview" alt="Logo">
                                        <input type="file" name="store_logo" class="form-control form-control-sm" accept="image/*" onchange="previewImage(this)">
                                    </div>
                                </div>
                                <div class="col-md-9">
                                    <div class="row g-3">
                                        <div class="col-md-8"><label class="form-label">Store Name</label><input type="text" name="store_name" class="form-control" value="<?php echo $store['store_name'] ?? ''; ?>" required></div>
                                        <div class="col-md-4"><label class="form-label">Currency Symbol</label><input type="text" name="currency_symbol" class="form-control" value="<?php echo $store['currency_symbol'] ?? '₹'; ?>"></div>
                                        <div class="col-md-4"><label class="form-label">GST Number</label><input type="text" name="gst_number" class="form-control" value="<?php echo $store['gst_number'] ?? ''; ?>"></div>
                                        <div class="col-md-4"><label class="form-label">Contact</label><input type="text" name="contact_number" class="form-control" value="<?php echo $store['contact_number'] ?? ''; ?>"></div>
                                        <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?php echo $store['email'] ?? ''; ?>"></div>
                                        <div class="col-12"><label class="form-label">Address</label><textarea name="store_address" class="form-control" rows="2"><?php echo $store['store_address'] ?? ''; ?></textarea></div>
                                    </div>
                                </div>
                                <div class="col-12 text-end"><button type="submit" name="update_store_settings" class="btn btn-dark px-5">SAVE CHANGES</button></div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="user-tab">
                <div class="row g-4">
                    <div class="col-md-4">
                        <div class="card-custom p-3">
                            <h6 class="fw-bold mb-3">Register New User</h6>
                            <form method="POST">
                                <div class="mb-2"><label class="form-label">Full Name</label><input type="text" name="full_name" class="form-control" required></div>
                                <div class="mb-2"><label class="form-label">Username</label><input type="text" name="username" class="form-control" required></div>
                                <div class="mb-2"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
                                <div class="mb-3">
                                    <label class="form-label">Role</label>
                                    <select name="role" class="form-select">
                                        <option value="admin">Admin</option>
                                        <option value="cashier">Cashier</option>
                                        <option value="technician">Technician</option>
                                    </select>
                                </div>
                                <button type="submit" name="add_user" class="btn btn-dark w-100">ADD USER</button>
                            </form>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card-custom">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="bg-light"><tr><th>User</th><th>Role</th><th class="text-end">Actions</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td><div class="fw-bold"><?php echo $u['full_name']; ?></div><div class="small text-muted">@<?php echo $u['username']; ?></div></td>
                                            <td><span class="badge bg-light text-dark"><?php echo strtoupper($u['role']); ?></span></td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary edit-user-btn" 
                                                    data-id="<?php echo $u['id']; ?>" 
                                                    data-name="<?php echo $u['full_name']; ?>" 
                                                    data-user="<?php echo $u['username']; ?>" 
                                                    data-role="<?php echo $u['role']; ?>"
                                                    data-bs-toggle="modal" data-bs-target="#editUserModal">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if($u['id'] != $_SESSION['user_id']): ?>
                                                    <a href="?delete_user=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="mb-2"><label class="form-label">Full Name</label><input type="text" name="full_name" id="edit_full_name" class="form-control" required></div>
                <div class="mb-2"><label class="form-label">Username</label><input type="text" name="username" id="edit_username" class="form-control" required></div>
                <div class="mb-2"><label class="form-label">Role</label>
                    <select name="role" id="edit_role" class="form-select">
                        <option value="admin">Admin</option>
                        <option value="cashier">Cashier</option>
                        <option value="technician">Technician</option>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label">New Password (leave blank to keep current)</label><input type="password" name="password" class="form-control"></div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="edit_user" class="btn btn-dark">Update User</button>
            </div>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function previewImage(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) { document.getElementById('imgPreview').src = e.target.result; }
            reader.readAsDataURL(input.files[0]);
        }
    }

    // Populate Edit Modal
    $('.edit-user-btn').click(function() {
        $('#edit_user_id').val($(this).data('id'));
        $('#edit_full_name').val($(this).data('name'));
        $('#edit_username').val($(this).data('user'));
        $('#edit_role').val($(this).data('role'));
    });
</script>
</body>
</html>
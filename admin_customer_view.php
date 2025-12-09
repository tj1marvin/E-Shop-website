<?php
session_start();

// Check if the user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// Ensure an ID is passed to view
if (!isset($_GET['id']) || empty($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: admin_customers.php?message=" . urlencode("Error: No user ID provided."));
    exit;
}

// --- Database Connection ---
$host = 'localhost';
$db = 'E_Shop';
$user = 'root'; 
$pass = '';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// --- Initialization ---
$user_id = (int)$_GET['id'];
$user_data = null;
$error_message = '';
$success_message = '';
$is_current_admin = $user_id === $_SESSION['user_id'];

// --- Function to fetch current user data ---
function fetchUserData($conn, $user_id) {
    $sql_fetch = "SELECT * FROM users WHERE id = ?";
    $stmt_fetch = $conn->prepare($sql_fetch);
    if (!$stmt_fetch) {
        error_log("Prepare failed: " . $conn->error);
        return null;
    }
    $stmt_fetch->bind_param("i", $user_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    $data = $result->fetch_assoc();
    $stmt_fetch->close();
    return $data;
}

// --- Handle POST Request (Update User) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['user_id']) && (int)$_POST['user_id'] === $user_id) {
    
    // 1. Fetch original data to compare and retain
    $original_user_data = fetchUserData($conn, $user_id);
    if (!$original_user_data) {
        $error_message = "Error: Cannot retrieve existing user data.";
    } else {
        
        // 2. Sanitize and validate inputs
        $username = trim($_POST['username']);
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']) ?: NULL; 
        $address = trim($_POST['address']) ?: NULL; 
        $user_role = $_POST['user_role'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        // Validation
        if (empty($first_name) || empty($last_name) || empty($email) || empty($username)) {
            $error_message = "First Name, Last Name, Username, and Email are required.";
        }
        
        // If the admin is trying to deactivate themselves, prevent it.
        if ($is_current_admin && $is_active === 0) {
            $error_message = "You cannot deactivate your own administrative account.";
            $is_active = 1; // Force active status back
        }
        
        // Check for role change of the current admin (prevent demoting oneself)
        if ($is_current_admin && $user_role !== 'admin') {
            $error_message = "You cannot change the role of your own active administrative account.";
            $user_role = 'admin'; // Force role back
        }

        // 3. Image Upload Handling (Profile Picture)
        $profile_pic_path = $original_user_data['profile_pic'] ?? null;
        $old_image_to_delete = null;
        $new_image_uploaded_successfully = false; 

        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == UPLOAD_ERR_OK && $_FILES['profile_pic']['size'] > 0) {
            $file_tmp_path = $_FILES['profile_pic']['tmp_name'];
            $file_name = $_FILES['profile_pic']['name'];
            $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            $allowed_extensions = array('jpg', 'jpeg', 'png', 'webp');
            $upload_dir = 'uploads/profiles/'; // Dedicated profile upload directory

            if (!is_dir($upload_dir)) {
                if (!mkdir($upload_dir, 0777, true)) {
                    $error_message = "Error creating profile upload directory. Check server permissions.";
                }
            }
            
            if (empty($error_message)) {
                if (in_array($file_extension, $allowed_extensions)) {
                    $new_file_name = uniqid('user_', true) . '.' . $file_extension;
                    $new_image_path = $upload_dir . $new_file_name;

                    if (move_uploaded_file($file_tmp_path, $new_image_path)) {
                        $profile_pic_path = $new_image_path;
                        $new_image_uploaded_successfully = true;
                        
                        if ($original_user_data['profile_pic'] && file_exists($original_user_data['profile_pic'])) {
                            $old_image_to_delete = $original_user_data['profile_pic']; 
                        }
                    } else {
                        $error_message = "Error uploading file: Failed to move uploaded file.";
                    }
                } else {
                    $error_message = "Invalid file type. Only JPG, PNG, and WebP are allowed.";
                }
            }
        }
        
        // 4. Database Update
        if (empty($error_message)) {
            
            $sql = "UPDATE users SET 
                    username=?, first_name=?, last_name=?, email=?, user_role=?, 
                    phone=?, address=?, is_active=?";
            
            $bind_types = "sssssssi";
            $bind_params = [
                &$username, &$first_name, &$last_name, &$email, &$user_role, 
                &$phone, &$address, &$is_active
            ];
            
            if ($new_image_uploaded_successfully) {
                $sql .= ", profile_pic = ?";
                $bind_types .= "s"; 
                $bind_params[] = &$profile_pic_path;
            }
            
            $sql .= " WHERE id=?";
            $bind_types .= "i";
            $bind_params[] = &$user_id;

            $stmt = $conn->prepare($sql);
            
            if ($stmt === false) {
                $error_message = "Database error (Prepare failed): " . $conn->error;
            } else {
                
                $bind_args = array_merge([$bind_types], $bind_params); 
                $bind_success = call_user_func_array([$stmt, 'bind_param'], $bind_args);

                if ($bind_success && $stmt->execute()) {
                    // Success: Delete the old image file
                    if ($old_image_to_delete && file_exists($old_image_to_delete)) {
                        unlink($old_image_to_delete);
                    }
                    
                    $_SESSION['success_message'] = "User #{$user_id} updated successfully!";
                    $stmt->close();
                    
                    // Redirect to self to prevent form resubmission and display updated data
                    header("Location: admin_customer_view.php?id={$user_id}");
                    exit;
                } else {
                    $error_message = "Error executing statement: " . $stmt->error;
                    $stmt->close();
                }
            }
        }
        
        // If update failed, use the entered data to repopulate the form
        $user_data = $original_user_data;
        $user_data['username'] = $username;
        $user_data['first_name'] = $first_name;
        $user_data['last_name'] = $last_name;
        $user_data['email'] = $email;
        $user_data['phone'] = $phone;
        $user_data['address'] = $address;
        $user_data['user_role'] = $user_role;
        $user_data['is_active'] = $is_active;
    }
}

// --- Fetch data for initial form load or error re-display ---
if ($user_data === null) {
    $user_data = fetchUserData($conn, $user_id);
}

if (!$user_data) {
    $conn->close();
    header("Location: admin_customers.php?message=" . urlencode("Error: User with ID {$user_id} not found."));
    exit;
}
$conn->close();

// Include the header view
include 'includes/header.php';
?>

<main id="main">
    <!-- Breadcrumb -->
    <section class="py-3 py-md-4 py-xl-5 bg-white border-bottom">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h1 class="h3 fw-bold">Edit User: #<?php echo htmlspecialchars($user_id); ?> - <?php echo htmlspecialchars($user_data['username']); ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb m-0 fs-7">
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_customers.php">Users List</a></li>
                            <li class="breadcrumb-item active" aria-current="page">View/Edit User</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
    </section>

    <!-- User Detail & Edit Form Section -->
    <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
        <div class="container">
            <div class="row g-4">
                
                <!-- Feedback Messages -->
                <?php if (!empty($_SESSION['success_message'])): ?>
                    <div class="col-12">
                        <div class="alert alert-success" role="alert">
                            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div class="col-12">
                        <div class="alert alert-danger" role="alert">
                            <i class="bi bi-x-octagon-fill me-2"></i><?= htmlspecialchars($error_message) ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="col-12">
                    <div class="card border-light shadow-sm">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-1">User Profile Information</h5>
                            <p class="text-muted mb-4">Last login: <?php echo $user_data['last_login'] ? date('Y-m-d H:i:s', strtotime($user_data['last_login'])) : 'Never'; ?></p>

                            <!-- User Edit Form -->
                            <form action="admin_customer_view.php?id=<?php echo $user_id; ?>" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user_id); ?>">

                                <div class="row g-3">
                                    
                                    <!-- Profile Picture -->
                                    <div class="col-12 d-flex align-items-center mb-3">
                                        <div class="me-4">
                                            <label class="form-label d-block">Current Picture</label>
                                            <?php 
                                                $img_src = ($user_data['profile_pic'] && file_exists($user_data['profile_pic'])) ? htmlspecialchars($user_data['profile_pic']) : 'https://placehold.co/100x100/adb5bd/ffffff?text=U';
                                            ?>
                                            <img src="<?php echo $img_src; ?>" alt="Profile Picture" class="rounded-circle border border-2" style="width: 100px; height: 100px; object-fit: cover;">
                                        </div>
                                        <div>
                                            <label for="profile_pic" class="form-label">Update Profile Picture</label>
                                            <input type="file" class="form-control" id="profile_pic" name="profile_pic" accept="image/*">
                                            <small class="form-text text-muted">Max file size 2MB. Leave blank to keep current image.</small>
                                        </div>
                                    </div>
                                    
                                    <!-- Username -->
                                    <div class="col-12 col-md-6">
                                        <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="username" name="username" required value="<?php echo htmlspecialchars($user_data['username']); ?>">
                                    </div>
                                    
                                    <!-- Email -->
                                    <div class="col-12 col-md-6">
                                        <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" id="email" name="email" required value="<?php echo htmlspecialchars($user_data['email']); ?>">
                                    </div>

                                    <!-- First Name -->
                                    <div class="col-12 col-md-6">
                                        <label for="first_name" class="form-label">First Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="first_name" name="first_name" required value="<?php echo htmlspecialchars($user_data['first_name']); ?>">
                                    </div>

                                    <!-- Last Name -->
                                    <div class="col-12 col-md-6">
                                        <label for="last_name" class="form-label">Last Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="last_name" name="last_name" required value="<?php echo htmlspecialchars($user_data['last_name']); ?>">
                                    </div>

                                    <!-- Phone -->
                                    <div class="col-12 col-md-6">
                                        <label for="phone" class="form-label">Phone</label>
                                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user_data['phone'] ?? ''); ?>">
                                    </div>
                                    
                                    <!-- User Role -->
                                    <div class="col-12 col-md-6">
                                        <label for="user_role" class="form-label">User Role <span class="text-danger">*</span></label>
                                        <select class="form-select" id="user_role" name="user_role" <?php echo $is_current_admin ? 'disabled' : ''; ?>>
                                            <option value="customer" <?php echo ($user_data['user_role'] === 'customer') ? 'selected' : ''; ?>>Customer</option>
                                            <option value="admin" <?php echo ($user_data['user_role'] === 'admin') ? 'selected' : ''; ?>>Admin</option>
                                        </select>
                                        <?php if ($is_current_admin): ?>
                                            <small class="form-text text-warning">Cannot change your own role.</small>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Address -->
                                    <div class="col-12">
                                        <label for="address" class="form-label">Address</label>
                                        <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($user_data['address'] ?? ''); ?></textarea>
                                    </div>

                                    <!-- Active Status -->
                                    <div class="col-12">
                                        <div class="form-check form-switch mt-3">
                                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" 
                                                <?php echo ($user_data['is_active'] ?? 1) ? 'checked' : ''; ?>
                                                <?php echo $is_current_admin ? 'disabled' : ''; ?>>
                                            <label class="form-check-label fw-bold" for="is_active">
                                                User Account Status: 
                                                <span class="ms-1 <?php echo ($user_data['is_active'] ?? 1) ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo ($user_data['is_active'] ?? 1) ? 'Active' : 'Inactive (Locked)'; ?>
                                                </span>
                                            </label>
                                            <?php if ($is_current_admin): ?>
                                                <small class="form-text text-warning d-block">Cannot deactivate your own administrative account.</small>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Submit Button -->
                                    <div class="col-12 mt-4">
                                        <button type="submit" class="btn btn-primary me-2">
                                            <i class="bi bi-save me-2"></i>Save User Details
                                        </button>
                                        <a href="admin_customers.php" class="btn btn-secondary">
                                            <i class="bi bi-arrow-left me-2"></i>Back to User List
                                        </a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<style>
.form-control, .form-select, .btn {
    border-radius: 0.5rem;
}
</style>

<?php
// Include the footer view
include 'includes/footer.php';
?>

<?php
// Start a session to manage user login state
session_start();

// Redirect to login page if user is not logged in
// In a real application, you would check a specific session variable, e.g., $_SESSION['admin_logged_in']
// For testing purposes, we will temporarily comment out this redirection.
/*
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php"); // Assuming you have a login page
    exit();
}
*/

// Generate a unique CSRF token for the session if it doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

include 'db_connection.php';

// Check if the database connection is valid
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Assume the admin is logged in with an ID of 1 for this example
// In a real application, you would get this from a session variable
$admin_id = 2;

// Fetch user data from the database, now using the 'users' table
$sql_select = "SELECT * FROM users WHERE id = ?";
// Always check if the prepare call was successful
if ($stmt_select = $conn->prepare($sql_select)) {
    $stmt_select->bind_param("i", $admin_id);
    $stmt_select->execute();
    $result = $stmt_select->get_result();
    $admin = $result->fetch_assoc();
    $stmt_select->close();

    // IMPORTANT SECURITY CHECK: Verify if the fetched user has the 'admin' role
    if ($admin['user_role'] !== 'admin') {
        die("Access denied. You do not have administrator privileges.");
    }

} else {
    // Handle the case where the prepare statement failed
    die("Error preparing statement: " . $conn->error);
}

// Handle profile update logic
$message = '';
$message_type = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check for CSRF token validity
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $message_type = 'danger';
    } else {
        // Sanitize and validate user input
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
    
        // Use the existing profile picture as the default
        $profile_pic = $admin['profile_pic'];

        // Handle profile image upload
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == 0) {
            // FIXED: Use consistent upload directory
            $upload_dir = 'assets/user_profile/';
            
            // Create directory if it doesn't exist
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            // Clean up the old profile pic path for comparison
            $old_pic_path = str_replace('/Applications/XAMPP/xamppfiles/htdocs/E_Shop/', '', $admin['profile_pic']);
            
            // Check if the old image is not the default and exists before trying to delete
            if (!empty($old_pic_path) && $old_pic_path !== 'default_profile.png' && file_exists($old_pic_path)) {
                // Warning: The `unlink()` function can fail if permissions are not set correctly.
                if (!unlink($old_pic_path)) {
                    // This warning can be a useful indicator of permission issues.
                    // For a live application, you might log this error instead of displaying it.
                    error_log("Failed to delete old profile image: " . $old_pic_path);
                }
            }

            // Get file details
            $file_name = $_FILES['profile_pic']['name'];
            $file_tmp = $_FILES['profile_pic']['tmp_name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $new_file_name = uniqid('profile_') . '.' . $file_ext;
            $upload_path = $upload_dir . $new_file_name;
            
            // Allowed file types
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            
            if (in_array($file_ext, $allowed_extensions)) {
                // A crucial security check: verify that the file was uploaded via HTTP POST
                if (is_uploaded_file($file_tmp)) {
                    if (move_uploaded_file($file_tmp, $upload_path)) {
                        // FIXED: Store relative path (not absolute)
                        $profile_pic = $upload_dir . $new_file_name;
                        
                        // Update session immediately
                        $_SESSION['profile_pic'] = $profile_pic;
                        
                        $message = "Profile image updated successfully.";
                        $message_type = 'success';
                    } else {
                        $message = "Failed to upload image. Check folder permissions.";
                        $message_type = 'danger';
                    }
                } else {
                    $message = "Potential file upload attack. File not from a valid upload.";
                    $message_type = 'danger';
                }
            } else {
                $message = "Invalid file type. Only JPG, JPEG, PNG, and GIF are allowed.";
                $message_type = 'danger';
            }
        }

        // Update the database with new profile data, now using the 'users' table
        $sql_update = "UPDATE users SET first_name=?, last_name=?, email=?, profile_pic=? WHERE id=?";
        // Always check if the prepare call was successful
        if ($stmt_update = $conn->prepare($sql_update)) {
            $stmt_update->bind_param("ssssi", $first_name, $last_name, $email, $profile_pic, $admin_id);
    
            if ($stmt_update->execute()) {
                // Update session variables
                $_SESSION['first_name'] = $first_name;
                $_SESSION['last_name'] = $last_name;
                $_SESSION['email'] = $email;
                
                $message = "Profile updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Error updating profile: " . $stmt_update->error;
                $message_type = 'danger';
            }
            $stmt_update->close();
        } else {
            // Handle the case where the prepare statement failed
            $message = "Error preparing update statement: " . $conn->error;
            $message_type = 'danger';
        }
    }
    
    // Re-fetch data to display the latest information
    if ($stmt_select = $conn->prepare($sql_select)) {
        $stmt_select->bind_param("i", $admin_id); // Re-bind the parameter
        if ($stmt_select->execute()) {
            $result = $stmt_select->get_result();
            if ($result) {
                $admin = $result->fetch_assoc();
            }
        }
        $stmt_select->close();
    }
}
$conn->close();

// Clean up profile pic path for display
$display_profile_pic = str_replace('/Applications/XAMPP/xamppfiles/htdocs/E_Shop/', '', $admin['profile_pic']);
if (empty($display_profile_pic) || !file_exists($display_profile_pic)) {
    $display_profile_pic = 'assets/img/profile/default_profile.png';
}

// Include the header file that contains the HTML head and opening body tags
include 'includes/header.php';
?>

<main id="main">

  <section class="py-3 py-md-4 py-xl-5 bg-light">
    <div class="container">
      <div class="row">
        <div class="col-12">
          <h1 class="h4">Profile</h1>
          <nav aria-label="breadcrumb">
            <ol class="breadcrumb m-0 fs-7">
              <li class="breadcrumb-item"><a class="link-primary text-decoration-none" href="admin_dashboard.php">Home</a></li>
              <li class="breadcrumb-item active" aria-current="page">Profile</li>
            </ol>
          </nav>
        </div>
      </div>
    </div>
  </section>

  <section class="pb-3 pb-md-4 pb-xl-5 bg-light">
    <div class="container">
      <div class="row gy-4 gy-lg-0">
        <div class="col-12 col-lg-4 col-xl-3">
          <div class="row gy-4">
            <div class="col-12">
              <div class="card widget-card border-light shadow-sm">
                <div class="card-header text-bg-primary">Welcome, <?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?></div>
                <div class="card-body">
                  <div class="text-center mb-3">
                    <img src="<?php echo htmlspecialchars($display_profile_pic); ?>" class="img-fluid rounded-circle" alt="Admin Profile" style="width: 150px; height: 150px; object-fit: cover;" onerror="this.src='assets/img/profile/default_profile.png'">
                  </div>
                  <h5 class="text-center mb-1"><?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?></h5>
                  <p class="text-center text-secondary mb-4"><?php echo htmlspecialchars($admin['email']); ?></p>
                </div>
              </div>
            </div>
          </div>
        </div>
        
        <div class="col-12 col-lg-8 col-xl-9">
          <div class="card widget-card border-light shadow-sm">
            <div class="card-body p-4">
              <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                  <?php echo $message; ?>
                  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
              <?php endif; ?>

              <h5 class="mb-3">Edit Profile</h5>
              <form action="admin_profile.php" method="POST" enctype="multipart/form-data">
                <!-- Add a hidden CSRF token field -->
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <div class="row gy-3 gy-xxl-4">
                  <div class="col-12">
                    <div class="row gy-2">
                      <label class="col-12 form-label m-0">Profile Image</label>
                      <div class="col-12">
                        <input type="file" name="profile_pic" class="form-control" accept="image/jpeg,image/jpg,image/png,image/gif">
                        <small class="text-muted">Allowed: JPG, JPEG, PNG, GIF</small>
                      </div>
                    </div>
                  </div>
                  <div class="col-12 col-md-6">
                    <label for="inputFirstName" class="form-label">First Name</label>
                    <input type="text" class="form-control" id="inputFirstName" name="first_name" value="<?php echo htmlspecialchars($admin['first_name']); ?>" required>
                  </div>
                  <div class="col-12 col-md-6">
                    <label for="inputLastName" class="form-label">Last Name</label>
                    <input type="text" class="form-control" id="inputLastName" name="last_name" value="<?php echo htmlspecialchars($admin['last_name']); ?>" required>
                  </div>
                  <div class="col-12 col-md-6">
                    <label for="inputEmail" class="form-label">Email</label>
                    <input type="email" class="form-control" id="inputEmail" name="email" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                  </div>
                  <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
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

<?php
// Include the footer file that contains the closing body and html tags, and scripts
include 'includes/footer.php';
<?php
// Include the header file, which handles session start, admin check, and standard HTML opening.
include 'includes/header.php';

// --- PDO Database Connection Setup (Consistency Check) ---
// This connection block establishes the $pdo object.

// Database Configuration
$host = 'localhost';
$db = 'E_Shop';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, 
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("<h1>Database Connection Failed</h1><p>Error: " . $e->getMessage() . "</p>");
}

// Global variable for displaying messages
$message = null;

// Define available roles for the dropdown
$available_roles = ['customer', 'editor', 'administrator'];

// --- PHP Logic for Handling Updates ---

/**
 * Handles all user update POST requests (toggle_status and update_role).
 * @param PDO $pdo The database connection object.
 */
function handleUserUpdate(PDO $pdo) {
    global $message, $available_roles;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    
    if (!$user_id) {
        $message = ['type' => 'danger', 'text' => 'Invalid User ID provided.'];
        return;
    }

    try {
        if ($action === 'toggle_status') {
            // SQL: UPDATE users SET is_active = 1 - is_active WHERE id = :user_id
            
            // --- MOCK STATUS UPDATE ---
            /*
            $stmt = $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = :user_id");
            $stmt->execute(['user_id' => $user_id]);
            */
            $message = ['type' => 'success', 'text' => "User ID $user_id status successfully toggled! (Mocked)"];

        } elseif ($action === 'update_role') {
            $new_role = filter_input(INPUT_POST, 'new_role', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            
            if (!in_array($new_role, $available_roles)) {
                $message = ['type' => 'danger', 'text' => 'Invalid role selected.'];
                return;
            }

            // SQL: UPDATE users SET user_role = :new_role WHERE id = :user_id

            // --- MOCK ROLE UPDATE ---
            /*
            $stmt = $pdo->prepare("UPDATE users SET user_role = :new_role WHERE id = :user_id");
            $stmt->execute(['new_role' => $new_role, 'user_id' => $user_id]);
            */
            $message = ['type' => 'success', 'text' => "User ID $user_id role successfully changed to **$new_role**! (Mocked)"];
        }

    } catch (\PDOException $e) {
        error_log("User Update Error: " . $e->getMessage());
        $message = ['type' => 'danger', 'text' => 'Database error during update operation.'];
    }
}

/**
 * Mocks the retrieval of all users from the database, now returning 'user_role'.
 * @param PDO $pdo The database connection object (unused in mock).
 * @return array An array of user data.
 */
function getAllUsers(PDO $pdo): array {
    // Mock Query: SELECT id, username, email, is_active, user_role, created_at FROM users ORDER BY created_at DESC
    return [
        [
            'id' => 101, 
            'username' => 'admin_user', 
            'email' => 'admin@shop.com', 
            'is_active' => 1, 
            'user_role' => 'administrator', 
            'created_at' => '2024-01-15 08:30:00'
        ],
        [
            'id' => 102, 
            'username' => 'jane_doe', 
            'email' => 'jane@example.com', 
            'is_active' => 1, 
            'user_role' => 'customer', 
            'created_at' => '2024-03-20 14:15:00'
        ],
        [
            'id' => 103, 
            'username' => 'john_editor', 
            'email' => 'john@example.com', 
            'is_active' => 0, 
            'user_role' => 'editor', 
            'created_at' => '2024-05-10 10:00:00'
        ],
        [
            'id' => 104, 
            'username' => 'ghost_account', 
            'email' => 'ghost@example.com', 
            'is_active' => 1, 
            'user_role' => 'customer', 
            'created_at' => '2024-07-01 19:22:00'
        ],
    ];
}

// --- Execution ---
handleUserUpdate($pdo);
$users = getAllUsers($pdo);
?>

<!-- Main content container (Bootstrap 5) -->
<main class="container py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5 text-success fw-bold">User Management Dashboard</h2>
            <p class="lead text-muted">Review, manage roles, and toggle active status for all user accounts.</p>
        </div>
    </div>

    <!-- Feedback Message -->
    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($message['type']); ?> alert-dismissible fade show" role="alert">
            <?php echo $message['text']; // Use echo instead of htmlspecialchars for styled output like **bold** ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow rounded-4 border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Username / Email</th>
                            <th scope="col">Status</th>
                            <th scope="col" style="width: 25%;">Role Management</th>
                            <th scope="col">Status Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No users found in the system.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($user['id']); ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-bold"><?php echo htmlspecialchars($user['username']); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars($user['email']); ?></div>
                                    </td>
                                    <td>
                                        <?php if ($user['is_active']): ?>
                                            <span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i> Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger"><i class="bi bi-x-circle-fill me-1"></i> Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Role Management Dropdown -->
                                    <td>
                                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                                            <input type="hidden" name="action" value="update_role">
                                            <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user['id']); ?>">
                                            
                                            <select name="new_role" class="form-select form-select-sm shadow-sm"
                                                    onchange="this.form.submit()" 
                                                    title="Change role for <?php echo htmlspecialchars($user['username']); ?>">
                                                
                                                <?php foreach ($available_roles as $role): ?>
                                                    <option value="<?php echo $role; ?>"
                                                            <?php echo ($user['user_role'] === $role) ? 'selected' : ''; ?>>
                                                        <?php echo ucfirst($role); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                    </td>

                                    <!-- Status Toggle Button -->
                                    <td>
                                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="d-inline">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user['id']); ?>">
                                            
                                            <button type="submit" class="btn btn-sm rounded-pill 
                                                <?php echo $user['is_active'] ? 'btn-outline-danger' : 'btn-outline-success'; ?>"
                                                onclick="return confirm('Are you sure you want to <?php echo $user['is_active'] ? 'deactivate' : 'activate'; ?> user <?php echo htmlspecialchars($user['username']); ?>? (Mocked action)')">
                                                <?php echo $user['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file
include 'includes/footer.php';
?>

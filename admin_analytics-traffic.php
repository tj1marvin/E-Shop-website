<?php
// Include the header file, which handles session start, admin check, and standard HTML opening.
include 'includes/header.php';

// --- PDO Database Connection Setup (Consistency Check) ---
// This connection block is included here for file independence and to establish the $pdo object.

// Database Configuration
$host = 'localhost';
$db = 'E_Shop';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // FIX: Corrected syntax here
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, 
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Attempt to establish the PDO connection
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // If connection fails, display a fatal error and stop execution
    die("<h1>Database Connection Failed</h1><p>Error: " . $e->getMessage() . "</p>");
}


// --- PHP Logic for Fetching Mock Traffic Data (Structured as PDO queries) ---
// Note: In a real system, these functions would query a dedicated 'traffic_logs' or similar table.
// They return simulated data here to demonstrate the front-end structure.

/**
 * Mocks the retrieval of total page views for the last 30 days.
 * @param PDO $pdo The database connection object (unused in mock).
 * @return string The total views formatted.
 */
function getTotalPageViewsLast30Days(PDO $pdo): string {
    // Mock Query: SELECT COUNT(*) FROM traffic_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    return number_format(56890);
}

/**
 * Mocks the retrieval of total unique visitors for the last 30 days.
 * @param PDO $pdo The database connection object (unused in mock).
 * @return string The total unique visitors formatted.
 */
function getUniqueVisitorsLast30Days(PDO $pdo): string {
    // Mock Query: SELECT COUNT(DISTINCT user_ip) FROM traffic_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    return number_format(12450);
}

/**
 * Mocks the retrieval of the top 5 most visited pages.
 * @param PDO $pdo The database connection object (unused in mock).
 * @return array An array of pages and their view counts.
 */
function getTopVisitedPages(PDO $pdo): array {
    // Mock Query: SELECT page_url, COUNT(*) as views FROM traffic_logs GROUP BY page_url ORDER BY views DESC LIMIT 5
    return [
        ['page_url' => '/products/best-seller-a', 'views' => 12500],
        ['page_url' => '/category/electronics', 'views' => 8400],
        ['page_url' => '/index.php', 'views' => 7150],
        ['page_url' => '/about-us.php', 'views' => 4500],
        ['page_url' => '/products/new-arrival-b', 'views' => 3200],
    ];
}

/**
 * Mocks the retrieval of traffic source breakdown.
 * @param PDO $pdo The database connection object (unused in mock).
 * @return array An array of sources and their percentages.
 */
function getTrafficSourceBreakdown(PDO $pdo): array {
    // Mock Query: SELECT source, COUNT(*) as count FROM traffic_logs GROUP BY source
    return [
        ['source' => 'Direct', 'percentage' => 40],
        ['source' => 'Google Search', 'percentage' => 35],
        ['source' => 'Social Media (Meta)', 'percentage' => 15],
        ['source' => 'Affiliate / Referral', 'percentage' => 10],
    ];
}

// Fetch all the mock data for the dashboard
$total_page_views = getTotalPageViewsLast30Days($pdo);
$unique_visitors = getUniqueVisitorsLast30Days($pdo);
$top_pages = getTopVisitedPages($pdo);
$traffic_sources = getTrafficSourceBreakdown($pdo);

?>

<!-- Main content container (Bootstrap 5) -->
<main class="container py-4">
    <div class="row">
        <div class="col-12 text-center mb-4">
            <h2 class="display-5 text-info fw-bold">Traffic Analytics Dashboard</h2>
            <p class="lead text-muted">Web traffic and user engagement insights.</p>
        </div>
    </div>
    
    <div class="row g-4 mb-5">
        <!-- Card for Total Page Views -->
        <div class="col-md-6 col-lg-6">
            <div class="card h-100 shadow border-0 rounded-4 bg-light-subtle">
                <div class="card-body d-flex flex-column justify-content-center text-center">
                    <h5 class="card-title text-muted text-uppercase fw-bold">Total Page Views (30 Days)</h5>
                    <div class="mt-2">
                         <span class="display-4 fw-bolder text-info">
                            <i class="bi bi-eye-fill me-2"></i><?php echo htmlspecialchars($total_page_views); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card for Unique Visitors -->
        <div class="col-md-6 col-lg-6">
            <div class="card h-100 shadow border-0 rounded-4 bg-light-subtle">
                <div class="card-body d-flex flex-column justify-content-center text-center">
                    <h5 class="card-title text-muted text-uppercase fw-bold">Unique Visitors (30 Days)</h5>
                    <div class="mt-2">
                         <span class="display-4 fw-bolder text-warning">
                            <i class="bi bi-person-fill me-2"></i><?php echo htmlspecialchars($unique_visitors); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Top Visited Pages -->
        <div class="col-lg-6">
            <div class="card shadow border-0 rounded-4 h-100">
                <div class="card-header bg-dark text-white text-center rounded-top-4">
                    <h5 class="mb-0">Top 5 Visited Pages</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (!empty($top_pages)): ?>
                        <ul class="list-group list-group-flush rounded-bottom-4">
                            <?php foreach ($top_pages as $index => $page): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span class="text-truncate" style="max-width: 70%;" title="<?php echo htmlspecialchars($page['page_url']); ?>">
                                        <?php echo htmlspecialchars($page['page_url']); ?>
                                    </span>
                                    <span class="badge bg-dark rounded-pill p-2"><?php echo number_format(htmlspecialchars($page['views'])); ?> views</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-center text-muted m-3">No page view data available.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Traffic Source Breakdown -->
        <div class="col-lg-6">
            <div class="card shadow border-0 rounded-4 h-100">
                <div class="card-header bg-primary text-white text-center rounded-top-4">
                    <h5 class="mb-0">Traffic Source Breakdown</h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($traffic_sources)): ?>
                        <ul class="list-group list-group-flush">
                            <?php 
                            $colors = ['primary', 'success', 'warning', 'info', 'danger'];
                            foreach ($traffic_sources as $index => $source): 
                                $color = $colors[$index % count($colors)];
                            ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold text-<?php echo $color; ?>">
                                        <?php echo htmlspecialchars($source['source']); ?>
                                    </span>
                                    <div class="d-flex align-items-center w-50">
                                        <div class="progress flex-grow-1 me-3" role="progressbar" style="height: 10px;">
                                            <div class="progress-bar bg-<?php echo $color; ?>" style="width: <?php echo htmlspecialchars($source['percentage']); ?>%"></div>
                                        </div>
                                        <span class="badge bg-<?php echo $color; ?> rounded-pill p-2">
                                            <?php echo htmlspecialchars($source['percentage']); ?>%
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-center text-muted m-0">No traffic source data available.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
// Include the footer file
include 'includes/footer.php';
?>

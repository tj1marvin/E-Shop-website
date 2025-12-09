<?php
/**
 * Admin General Settings
 *
 * This file provides a dashboard for managing general site settings,
 * including site title, contact information, and logo.
 *
 * NOTE: This is a simplified example using a static array. In a real-world
 * application, these settings would be managed in a database.
 */

// --- SIMULATED DATABASE DATA ---
// Array to represent the current site settings.
$settings_data = [
    'site_title' => 'My Awesome Website',
    'contact_email' => 'contact@myawesomewebsite.com',
    'site_logo_url' => 'https://placehold.co/150x50/E0E7FF/4338CA?text=Logo',
    'message' => ''
];

// In a real application, you would handle form submission here
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and save POST data to the database
    // For this example, we just update the local array and set a message
    $settings_data['site_title'] = htmlspecialchars($_POST['site_title'] ?? '');
    $settings_data['contact_email'] = htmlspecialchars($_POST['contact_email'] ?? '');
    $settings_data['message'] = 'Settings saved successfully!';
}

// Include the header for consistent page layout
include 'includes/header.php';
?>

<!-- Main Content -->
<div class="container mx-auto p-4 md:p-6 bg-white rounded-lg shadow-md">
    <div class="flex justify-between items-center mb-6">
        <h2 class="text-2xl font-bold text-gray-800">General Settings</h2>
    </div>
    <p class="text-gray-600 mb-6">Manage the core settings for your website.</p>

    <!-- Success Message -->
    <?php if (!empty($settings_data['message'])) : ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
            <span class="block sm:inline"><?= htmlspecialchars($settings_data['message']) ?></span>
        </div>
    <?php endif; ?>

    <!-- Settings Form -->
    <form action="" method="POST" enctype="multipart/form-data">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Site Title Field -->
            <div>
                <label for="site_title" class="block text-sm font-medium text-gray-700">Site Title</label>
                <input type="text" id="site_title" name="site_title" value="<?= htmlspecialchars($settings_data['site_title']) ?>" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition-colors" required>
            </div>

            <!-- Contact Email Field -->
            <div>
                <label for="contact_email" class="block text-sm font-medium text-gray-700">Contact Email</label>
                <input type="email" id="contact_email" name="contact_email" value="<?= htmlspecialchars($settings_data['contact_email']) ?>" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-indigo-500 focus:border-indigo-500 transition-colors" required>
            </div>
            
            <!-- Site Logo Field -->
            <div class="md:col-span-2">
                <label for="site_logo" class="block text-sm font-medium text-gray-700">Site Logo</label>
                <div class="mt-1 flex items-center space-x-4">
                    <div class="flex-shrink-0">
                        <img src="<?= htmlspecialchars($settings_data['site_logo_url']) ?>" alt="Site Logo" class="h-12 w-auto rounded-lg shadow-md border border-gray-200">
                    </div>
                    <label class="cursor-pointer bg-white py-2 px-3 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 hover:bg-gray-50 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-indigo-500">
                        <span>Change logo</span>
                        <input id="site_logo" name="site_logo" type="file" class="sr-only">
                    </label>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="mt-8 pt-6 border-t border-gray-200">
            <button type="submit" class="w-full md:w-auto px-6 py-3 bg-indigo-600 text-white rounded-full shadow-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors font-bold">
                Save Changes
            </button>
        </div>
    </form>
</div>

<?php
// Include the footer for consistent page layout
include 'includes/footer.php';
?>

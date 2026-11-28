<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
$file = 'api_load_admin_donors.php';
$output = [];
$return_var = 0;
exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $return_var);
echo "exec exit code: $return_var\n";
echo "exec output:\n" . implode("\n", $output) . "\n";
exit;
$message = '';

if (isset($_GET['action']) && $_GET['action'] === 'login_dev') {
    $check = $conn->query("SELECT * FROM receivers WHERE hn_number = 'dev'");
    
    // If it doesn't exist, create it automatically!
    if (!$check || $check->num_rows == 0) {
        $name = 'Developer';
        $class = 'DEV';
        $hn = 'dev';
        $regno = '000';
        $password = 'dev@123';
        $conn->query("INSERT INTO receivers (name, class_name, reg_number, hn_number, password) VALUES ('$name', '$class', '$regno', '$hn', '$password')");
        $check = $conn->query("SELECT * FROM receivers WHERE hn_number = 'dev'");
    }

    if ($check && $check->num_rows > 0) {
        $student = $check->fetch_assoc();
        $_SESSION['receiver_id'] = $student['id'];
        $_SESSION['receiver_name'] = $student['name'];
        $_SESSION['receiver_class'] = $student['class_name'];
        $_SESSION['receiver_reg'] = $student['reg_number'];
        header('Location: dashboard-receiver.php');
        exit;
    } else {
        $message = "Error: Could not automatically create the Developer test account.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'create_dev_receiver') {
        $name = 'Developer';
        $class = 'DEV';
        $hn = 'dev';
        $regno = '000';
        $password = 'dev@123';
        
        $check = $conn->query("SELECT id FROM receivers WHERE hn_number = 'dev'");
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO receivers (name, class_name, reg_number, hn_number, password) VALUES ('$name', '$class', '$regno', '$hn', '$password')");
            $message = "Developer Campaigner account created! You can now login with Class: DEV, HN: dev, Password: dev@123";
        } else {
            $message = "Developer Campaigner account already exists! (Class: DEV, HN: dev, Password: dev@123)";
        }
    }
    elseif (isset($_POST['action']) && $_POST['action'] === 'clear_donations') {
        $conn->query("SET FOREIGN_KEY_CHECKS = 0");
        $conn->query("TRUNCATE TABLE donations");
        $conn->query("SET FOREIGN_KEY_CHECKS = 1");
        $message = "Successfully deleted all entered donations! Campaigners are kept safe.";
    }
    elseif (isset($_POST['action']) && $_POST['action'] === 'reset_receivers') {
        $conn->query("SET FOREIGN_KEY_CHECKS = 0");
        $conn->query("TRUNCATE TABLE donations");
        $conn->query("TRUNCATE TABLE receivers");
        $conn->query("SET FOREIGN_KEY_CHECKS = 1");
        $message = "Successfully deleted all receivers and donations data!";
    }
    elseif (isset($_FILES['csv_file'])) {
        $file = $_FILES['csv_file']['tmp_name'];
        if ($file) {
            $handle = fopen($file, "r");
            if ($handle !== FALSE) {
                $header = fgetcsv($handle, 1000, ","); // Skip header
                $count = 0;
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    // Assuming columns: SL, CLASS, HN, REG, CANDIDATE NAME, PLACE
                    $name = $conn->real_escape_string($data[4] ?? '');
                    $class = $conn->real_escape_string($data[1] ?? '');
                    $regno = $conn->real_escape_string($data[3] ?? '');
                    $hn = $conn->real_escape_string($data[2] ?? '');
                    if ($name && $class) {
                        $password = strtolower(str_replace(' ', '', $hn)) . '@123';
                        $sql = "INSERT INTO receivers (name, class_name, reg_number, hn_number, password) VALUES ('$name', '$class', '$regno', '$hn', '$password')";
                        $conn->query($sql);
                        $count++;
                    }
                }
                fclose($handle);
                $message = "Successfully imported $count receivers!";
            }
        }
    }
    elseif (isset($_FILES['template_image'])) {
        $target_dir = "uploads/";
        if(!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        $target_file = $target_dir . "receipt_template.jpg";
        if(move_uploaded_file($_FILES["template_image"]["tmp_name"], $target_file)) {
            $message = "Receipt template uploaded successfully!";
        }
    }
    elseif (isset($_POST['action']) && $_POST['action'] === 'update_receipt_settings') {
        $fields = ['receipt_no', 'date', 'donor_name', 'address', 'amount', 'receiver_name', 'plan', 'months_grid'];
        foreach($fields as $f) {
            if(isset($_POST[$f.'_x'])) {
                $x = (int)$_POST[$f.'_x'];
                $y = (int)$_POST[$f.'_y'];
                $size = (int)$_POST[$f.'_size'];
                $weight = $conn->real_escape_string($_POST[$f.'_weight'] ?? '500');
                $family = $conn->real_escape_string($_POST[$f.'_family'] ?? 'Poppins');
                $align = $conn->real_escape_string($_POST[$f.'_align']);
                $color = $conn->real_escape_string($_POST[$f.'_color']);
                
                $conn->query("INSERT INTO receipt_settings (key_name, x_pos, y_pos, font_size, font_weight, font_family, align, color) VALUES ('$f', $x, $y, $size, '$weight', '$family', '$align', '$color') ON DUPLICATE KEY UPDATE x_pos=$x, y_pos=$y, font_size=$size, font_weight='$weight', font_family='$family', align='$align', color='$color'");
            }
        }
        $message = "Receipt settings saved successfully!";
    }
    elseif (isset($_POST['action']) && $_POST['action'] === 'upload_font') {
        $font_family = $conn->real_escape_string($_POST['font_family'] ?? '');
        $font_weight = $conn->real_escape_string($_POST['font_weight'] ?? '400');
        if ($font_family && isset($_FILES['font_file'])) {
            $target_dir = "uploads/fonts/";
            if(!is_dir($target_dir)) mkdir($target_dir, 0777, true);
            $filename = basename($_FILES["font_file"]["name"]);
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (in_array($ext, ['woff', 'woff2', 'ttf', 'otf'])) {
                $sanitized_name = preg_replace('/[^a-zA-Z0-9_-]/', '', $font_family) . '_' . $font_weight . '.' . $ext;
                $target_file = $target_dir . $sanitized_name;
                if(move_uploaded_file($_FILES["font_file"]["tmp_name"], $target_file)) {
                    $conn->query("INSERT INTO uploaded_fonts (font_family, font_weight, file_path) VALUES ('$font_family', '$font_weight', '$target_file')");
                    $message = "Font uploaded and registered successfully!";
                } else {
                    $message = "Error uploading font file.";
                }
            } else {
                $message = "Invalid file type. Only woff, woff2, ttf, otf are allowed.";
            }
        }
    }
    elseif (isset($_POST['action']) && $_POST['action'] === 'delete_font') {
        $font_id = (int)$_POST['font_id'];
        $font_res = $conn->query("SELECT * FROM uploaded_fonts WHERE id = $font_id");
        if ($font_res && $font = $font_res->fetch_assoc()) {
            if (file_exists($font['file_path'])) {
                unlink($font['file_path']);
            }
            $conn->query("DELETE FROM uploaded_fonts WHERE id = $font_id");
            $message = "Font deleted successfully!";
        }
    }
}

// Fetch current settings & uploaded fonts AFTER any POST mutations
$r_settings = [];
$res = $conn->query("SELECT * FROM receipt_settings");
if($res) {
    while($row = $res->fetch_assoc()) {
        $r_settings[$row['key_name']] = $row;
    }
}
$settings_json = json_encode($r_settings);

$uploaded_fonts = [];
$fonts_res = $conn->query("SELECT DISTINCT font_family, font_weight, file_path FROM uploaded_fonts");
if ($fonts_res) {
    while ($f = $fonts_res->fetch_assoc()) {
        $uploaded_fonts[] = $f;
    }
}

$all_fonts_list = [];
$all_fonts_res = $conn->query("SELECT * FROM uploaded_fonts ORDER BY font_family, font_weight");
if ($all_fonts_res) {
    while ($f = $all_fonts_res->fetch_assoc()) {
        $all_fonts_list[] = $f;
    }
}

// Fetch overall stats for the dashboard
$stats_q = $conn->query("SELECT 
    (SELECT COUNT(*) FROM receivers) as total_receivers,
    (SELECT COUNT(*) FROM donations) as total_donations,
    (SELECT COALESCE(SUM(amount), 0) FROM donations) as total_amount,
    (SELECT COALESCE(SUM(amount), 0) FROM donations WHERE is_verified = 1) as verified_amount
");
$sys_stats = $stats_q ? $stats_q->fetch_assoc() : ['total_receivers'=>0, 'total_donations'=>0, 'total_amount'=>0, 'verified_amount'=>0];

$classes = [];
$c_res = $conn->query("SELECT DISTINCT class_name FROM receivers WHERE class_name != '' ORDER BY class_name");
if ($c_res) {
    while($cr = $c_res->fetch_assoc()){
        $classes[] = $cr['class_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en" x-data="{ currentTab: localStorage.getItem('devCurrentTab') || 'dashboard', isAuthenticated: false, loginUser: '', loginPass: '', error: '', darkMode: false }" x-init="$watch('currentTab', val => localStorage.setItem('devCurrentTab', val))" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Developer Settings | AL MAHABAH</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        // Premium Markaz Logo Gradient Palette
                        magenta: '#1b6fa8', // Royal Blue
                        crimson: '#1778b0', // Intermediate Royal Blue
                        coral: '#5cc3eb', // Cyan Gradient Accent
                        apricot: '#FBA85B',
                        peach: '#FDD884',
                        cream: '#f0f9ff', // Light Ice Blue
                        lime: '#D7F395',
                        sage: '#A2DE9F',
                        mint: '#2ba9e0', // Bright Cyan
                        sky: '#2fa8df', // Sky Cyan
                        indigo: '#0f4c81', // Deep Markaz Blue
                        
                        // Backwards compatibility aliases
                        darkblue: '#0f4c81',
                        royalblue: '#1b6fa8',
                        skyblue: '#f0f9ff',
                        cyanblue: '#2ba9e0',
                        accentgold: '#FDD884',
                    }
                }
            }
        }
    </script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
    <?php foreach ($uploaded_fonts as $font): ?>
    @font-face {
        font-family: '<?php echo htmlspecialchars($font['font_family']); ?>';
        font-weight: <?php echo htmlspecialchars($font['font_weight']); ?>;
        src: url('<?php echo htmlspecialchars($font['file_path']); ?>');
        font-display: swap;
    }
    <?php endforeach; ?>
    </style>
    <!-- Custom CSS -->
    <link rel="stylesheet" href="styles.css">
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100 transition-colors duration-300 antialiased font-sans">

    <!-- Developer Login Screen -->
    <div x-show="!isAuthenticated" class="min-h-screen flex items-center justify-center bg-gray-900 dark:bg-gray-950 islamic-pattern-bg p-4">
        <div class="bg-white/90 dark:bg-gray-900/80 backdrop-blur-xl p-8 md:p-10 rounded-3xl shadow-2xl w-full max-w-md border border-white/20 dark:border-gray-800/80 transition-all duration-300 hover:shadow-indigo-500/10">
            <div class="text-center mb-8">
                <div class="w-16 h-16 bg-gradient-to-br from-indigo via-magenta to-coral rounded-2xl flex items-center justify-center text-white text-3xl shadow-xl shadow-magenta/15 mx-auto mb-4 animate-pulse">
                    <i class="fa-solid fa-code"></i>
                </div>
                <h2 class="text-3xl font-extrabold text-gray-950 dark:text-white tracking-tight">Developer Access</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-2">Restricted Studio Area</p>
            </div>
            
            <form @submit.prevent="if((loginUser === 'Mahabha@26' && loginPass === '7860786') || (loginUser === 'Mahabha Admin' && loginPass === 'Mahabha@2k26')) { isAuthenticated = true; error = ''; } else { error = 'Invalid credentials'; }">
                <div class="mb-5">
                    <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Username</label>
                    <div class="relative">
                        <i class="fa-solid fa-user absolute left-4 top-3.5 text-gray-400 text-sm"></i>
                        <input type="text" x-model="loginUser" class="w-full py-3.5 pl-11 pr-4 bg-gray-50 dark:bg-gray-800/50 border border-gray-200 dark:border-gray-700/50 rounded-xl focus:border-coral dark:focus:border-coral outline-none text-gray-950 dark:text-white transition duration-200" placeholder="Enter developer username" required>
                    </div>
                </div>
                <div class="mb-6">
                    <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Password</label>
                    <div class="relative">
                        <i class="fa-solid fa-lock absolute left-4 top-3.5 text-gray-400 text-sm"></i>
                        <input type="password" x-model="loginPass" class="w-full py-3.5 pl-11 pr-4 bg-gray-50 dark:bg-gray-800/50 border border-gray-200 dark:border-gray-700/50 rounded-xl focus:border-coral dark:focus:border-coral outline-none text-gray-950 dark:text-white transition duration-200" placeholder="••••••••" required>
                    </div>
                </div>
                <div x-show="error" class="bg-red-500/10 border border-red-500/20 text-crimson text-sm rounded-xl p-3.5 mb-5 font-semibold text-center" x-text="error" x-transition></div>
                
                <button type="submit" class="w-full bg-gradient-to-r from-indigo via-magenta to-coral hover:from-magenta hover:to-coral text-white font-bold py-3.5 rounded-xl transition duration-300 shadow-lg shadow-indigo-500/10 hover:shadow-coral/20 transform hover:-translate-y-0.5">
                    Verify & Enter Console
                </button>
                
                <a href="dashboard-admin.php" class="block text-center mt-6 text-sm text-gray-400 hover:text-indigo dark:hover:text-peach font-medium transition">
                    <i class="fa-solid fa-arrow-left text-xs mr-1"></i> Return to Admin Panel
                </a>
            </form>
        </div>
    </div>

    <!-- Developer Dashboard -->
    <div x-show="isAuthenticated" class="flex h-screen overflow-hidden" style="display: none;" x-cloak>
        
        <!-- Sidebar -->
        <div class="w-64 bg-indigo text-white flex flex-col shadow-2xl border-r border-indigo-800/30 shrink-0">
            <!-- Header -->
            <div class="flex items-center justify-center py-6 border-b border-indigo-800/20">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-white/10 backdrop-blur border border-white/20 rounded-full flex items-center justify-center text-white font-bold text-lg shadow-lg">
                        <i class="fa-solid fa-code"></i>
                    </div>
                    <span class="text-xl font-extrabold tracking-wider bg-gradient-to-r from-cream via-peach to-apricot bg-clip-text text-transparent">Dev Console</span>
                </div>
            </div>
            
            <!-- Dev Profile -->
            <div class="mt-6 px-6 text-center">
                <div class="relative inline-block">
                    <img :src="'https://ui-avatars.com/api/?name=Dev+Console&background=F3723F&color=fff'" class="w-16 h-16 rounded-full mx-auto border-3 border-indigo-400/50 shadow-xl transition-transform duration-300 hover:scale-105">
                    <span class="absolute bottom-0 right-0 block h-4 w-4 rounded-full ring-2 ring-indigo bg-mint"></span>
                </div>
                <h3 class="font-bold text-md text-cream mt-2">Studio Dev</h3>
                <p class="text-indigo-200 text-xs">Mahabha@26</p>
            </div>
            
            <!-- Navigation -->
            <nav class="flex-1 px-4 py-8 space-y-1.5 overflow-y-auto">
                <a @click="currentTab = 'dashboard'" :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'dashboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'dashboard'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-chart-line w-6 text-lg" :class="currentTab === 'dashboard' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">System Overview</span>
                </a>
                <a @click="currentTab = 'receivers'" :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'receivers', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'receivers'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-users w-6 text-lg" :class="currentTab === 'receivers' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Bulk Campaigners</span>
                </a>
                <a @click="currentTab = 'receipt'" :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'receipt', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'receipt'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-receipt w-6 text-lg" :class="currentTab === 'receipt' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Receipt Settings</span>
                </a>
                <a @click="currentTab = 'class_dashboard'" :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'class_dashboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'class_dashboard'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-laptop-code w-6 text-lg" :class="currentTab === 'class_dashboard' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Class Dashboards</span>
                </a>
                <a @click="currentTab = 'ui'" :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'ui', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'ui'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-palette w-6 text-lg" :class="currentTab === 'ui' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">UI & Banners</span>
                </a>
            </nav>
            
            <!-- Sidebar Footer -->
            <div class="p-4 border-t border-indigo-800/30 bg-indigo-950/20 space-y-2">
                <a href="dashboard-admin.php?dev=true" target="_blank" class="flex items-center px-4 py-2.5 rounded-lg text-sm text-indigo-200 hover:text-white hover:bg-white/5 transition-all">
                    <i class="fa-solid fa-shield-halved w-6 text-md text-coral"></i>
                    <span class="mx-2 font-semibold">Check Admin Panel</span>
                </a>
                <a href="developer.php?action=login_dev" target="_blank" class="flex items-center px-4 py-2.5 rounded-lg text-sm text-indigo-200 hover:text-white hover:bg-white/5 transition-all">
                    <i class="fa-solid fa-user-graduate w-6 text-md text-coral"></i>
                    <span class="mx-2 font-semibold">Check Campaigner Panel</span>
                </a>
                <a href="dashboard-admin.php" class="flex items-center px-4 py-2.5 rounded-lg text-sm text-indigo-400 hover:text-white hover:bg-white/5 transition-all mt-2 pt-2 border-t border-indigo-800/50">
                    <i class="fa-solid fa-arrow-left w-6 text-md"></i>
                    <span class="mx-2 font-semibold">Exit Console</span>
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col min-w-0 overflow-y-auto bg-gray-50 dark:bg-gray-950 transition-colors duration-300">
            <!-- Header -->
            <header class="bg-white dark:bg-gray-900 border-b border-gray-200/80 dark:border-gray-800/50 px-8 py-4 flex justify-between items-center sticky top-0 z-40 transition-colors">
                <h2 class="text-xl font-extrabold text-gray-950 dark:text-white tracking-tight" x-text="
                    currentTab === 'dashboard' ? 'System Overview & Diagnostics' :
                    currentTab === 'receivers' ? 'Bulk Campaigner Management' : 
                    currentTab === 'class_dashboard' ? 'Class Dashboards' :
                    currentTab === 'receipt' ? 'Receipt Studio' : 'UI & Branding Settings'
                "></h2>
                
                <div class="flex items-center gap-4">
                    <!-- Theme Toggler -->
                    <button @click="darkMode = !darkMode" class="p-2.5 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 transition shadow-inner">
                        <i class="fa-solid text-md" :class="darkMode ? 'fa-sun text-peach' : 'fa-moon text-indigo'"></i>
                    </button>
                    
                    <!-- Quick Profile Badge -->
                    <div class="hidden sm:flex items-center gap-3 px-3 py-1.5 rounded-full bg-gray-50 dark:bg-gray-800 border border-gray-150 dark:border-gray-700/50">
                        <div class="w-8 h-8 rounded-full bg-indigo/10 flex items-center justify-center text-indigo dark:text-coral font-bold text-sm">
                            D
                        </div>
                        <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Dev</span>
                    </div>
                </div>
            </header>
            
            <!-- Main Content Container -->
            <main class="p-4 sm:p-6 md:p-8 flex-grow min-w-0 overflow-x-hidden">
                
                <!-- Dashboard Tab -->
                <div x-show="currentTab === 'dashboard'" x-transition>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-gray-500 dark:text-gray-400 font-bold text-sm uppercase tracking-wider">Total Campaigners</h3>
                                <div class="w-10 h-10 rounded-full bg-indigo/10 flex items-center justify-center text-indigo dark:text-peach"><i class="fa-solid fa-users"></i></div>
                            </div>
                            <div class="text-3xl font-black text-gray-950 dark:text-white"><?php echo number_format($sys_stats['total_receivers']); ?></div>
                        </div>
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-gray-500 dark:text-gray-400 font-bold text-sm uppercase tracking-wider">Total Donations</h3>
                                <div class="w-10 h-10 rounded-full bg-mint/10 flex items-center justify-center text-mint"><i class="fa-solid fa-receipt"></i></div>
                            </div>
                            <div class="text-3xl font-black text-gray-950 dark:text-white"><?php echo number_format($sys_stats['total_donations']); ?></div>
                        </div>
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-gray-500 dark:text-gray-400 font-bold text-sm uppercase tracking-wider">Total Amount</h3>
                                <div class="w-10 h-10 rounded-full bg-coral/10 flex items-center justify-center text-coral"><i class="fa-solid fa-indian-rupee-sign"></i></div>
                            </div>
                            <div class="text-3xl font-black text-green-500">&#8377;<?php echo number_format($sys_stats['total_amount'], 2); ?></div>
                        </div>
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-gray-500 dark:text-gray-400 font-bold text-sm uppercase tracking-wider">Verified Amount</h3>
                                <div class="w-10 h-10 rounded-full bg-emerald-500/10 flex items-center justify-center text-emerald-500"><i class="fa-solid fa-check-double"></i></div>
                            </div>
                            <div class="text-3xl font-black text-emerald-500">&#8377;<?php echo number_format($sys_stats['verified_amount'], 2); ?></div>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6">
                        <h3 class="text-lg font-bold text-gray-950 dark:text-white mb-4">System Diagnostics</h3>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center p-4 bg-gray-50 dark:bg-gray-800/50 rounded-xl border border-gray-100 dark:border-gray-800">
                                <div>
                                    <div class="font-bold text-gray-800 dark:text-gray-200">Database Connection</div>
                                    <div class="text-sm text-gray-500 dark:text-gray-400">Status of the MySQL connection</div>
                                </div>
                                <div class="px-3 py-1 bg-green-100 text-green-700 rounded-lg text-xs font-bold border border-green-200"><i class="fa-solid fa-check mr-1"></i> Connected</div>
                            </div>
                            <div class="flex justify-between items-center p-4 bg-gray-50 dark:bg-gray-800/50 rounded-xl border border-gray-100 dark:border-gray-800">
                                <div>
                                    <div class="font-bold text-gray-800 dark:text-gray-200">PHP Version</div>
                                    <div class="text-sm text-gray-500 dark:text-gray-400">Server environment</div>
                                </div>
                                <div class="text-sm font-mono bg-gray-200 dark:bg-gray-700 px-2 py-1 rounded text-gray-700 dark:text-gray-300"><?php echo phpversion(); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Campaigners Tab -->
                <div x-show="currentTab === 'receivers'" x-transition style="display: none;">
                    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 mb-8">
                        <div class="flex items-center gap-3 mb-4 pb-2 border-b border-gray-100 dark:border-gray-800">
                            <div class="w-8 h-8 bg-indigo/10 rounded-lg flex items-center justify-center text-indigo dark:text-peach">
                                <i class="fa-solid fa-file-excel"></i>
                            </div>
                            <h3 class="text-lg font-bold text-gray-950 dark:text-white">Upload Bulk Campaigners</h3>
                        </div>
                        
                        <div class="grid md:grid-cols-2 gap-6">
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Upload a CSV file containing student details (SL, CLASS, HN, REG, CANDIDATE NAME, PLACE). The system will automatically generate simple passwords for each receiver.</p>
                                <?php if($message): ?>
                                    <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-250 dark:border-emerald-800/30 text-mint px-4 py-3 rounded-xl relative mb-6 font-semibold text-sm flex items-center gap-2">
                                        <i class="fa-solid fa-circle-check text-md"></i>
                                        <span><?php echo $message; ?></span>
                                    </div>
                                <?php endif; ?>
                                <form action="developer.php" method="POST" enctype="multipart/form-data">
                                    <div class="border-2 border-dashed border-gray-300 dark:border-gray-700 rounded-2xl p-8 text-center hover:border-coral dark:hover:border-coral transition bg-gray-50 dark:bg-gray-900/50">
                                        <i class="fa-solid fa-file-csv text-5xl text-mint mb-3"></i>
                                        <input type="file" name="csv_file" accept=".csv" required class="w-full mt-4 text-sm text-gray-500 dark:text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo/10 file:text-indigo dark:file:bg-peach/10 dark:file:text-peach hover:file:bg-indigo/20">
                                        <p class="text-xs text-gray-400 mt-2">.csv only (Save Excel as CSV)</p>
                                    </div>
                                    <button type="submit" class="mt-4 w-full bg-gradient-to-r from-indigo to-sky hover:from-sky hover:to-indigo text-white font-bold py-3 rounded-xl transition shadow-md shadow-indigo-500/10">
                                        Process & Generate Passwords
                                    </button>
                                </form>
                            </div>
                            
                            <div class="bg-indigo/5 dark:bg-indigo-950/10 rounded-2xl p-6 border border-indigo-200/20 dark:border-indigo-800/10">
                                <h4 class="font-bold text-indigo dark:text-peach mb-3 flex items-center gap-2">
                                    <i class="fa-solid fa-circle-info"></i> Instructions
                                </h4>
                                <ul class="list-none text-sm text-gray-600 dark:text-gray-300 space-y-3.5">
                                    <li class="flex items-start gap-2.5">
                                        <span class="w-5 h-5 rounded-full bg-indigo/10 flex items-center justify-center text-xs text-indigo font-bold shrink-0 mt-0.5">1</span>
                                        <span>Ensure columns are named exactly: <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">SL</code>, <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">CLASS</code>, <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">HN</code>, <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">REG</code>, <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">CANDIDATE NAME</code>, <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">PLACE</code>.</span>
                                    </li>
                                    <li class="flex items-start gap-2.5">
                                        <span class="w-5 h-5 rounded-full bg-indigo/10 flex items-center justify-center text-xs text-indigo font-bold shrink-0 mt-0.5">2</span>
                                        <span>Passwords will be generated automatically (e.g., <code class="bg-white dark:bg-gray-800 px-1.5 py-0.5 rounded font-mono text-xs text-coral font-bold">hn15@123</code>).</span>
                                    </li>
                                    <li class="flex items-start gap-2.5">
                                        <span class="w-5 h-5 rounded-full bg-indigo/10 flex items-center justify-center text-xs text-indigo font-bold shrink-0 mt-0.5">3</span>
                                        <span>Admins can view these passwords in the Admin Dashboard receivers management table.</span>
                                    </li>
                                    <li class="flex items-start gap-2.5">
                                        <span class="w-5 h-5 rounded-full bg-indigo/10 flex items-center justify-center text-xs text-indigo font-bold shrink-0 mt-0.5">4</span>
                                        <span>Students only need their Class, HN, and password to login. Registration is not required.</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6">
                        <div class="flex flex-col sm:flex-row justify-between sm:items-center mb-6 pb-2 border-b border-gray-100 dark:border-gray-800 gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-mint/10 rounded-lg flex items-center justify-center text-mint">
                                    <i class="fa-solid fa-file-arrow-down"></i>
                                </div>
                                <h3 class="text-lg font-bold text-gray-950 dark:text-white">Download Data & Passwords</h3>
                            </div>
                            <button class="bg-mint hover:bg-mint/90 text-white text-sm font-bold px-4 py-2.5 rounded-xl transition flex items-center gap-2 shadow-md shadow-mint/10"><i class="fa-solid fa-download"></i> Download All (Excel)</button>
                        </div>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Download a complete list of receivers including their auto-generated passwords to distribute to class representatives.</p>
                        
                        <div class="overflow-x-auto rounded-xl border border-gray-150 dark:border-gray-800">
                            <table class="w-full text-left text-sm border-collapse">
                                <thead>
                                    <tr class="bg-gray-50 dark:bg-gray-900 text-xs uppercase tracking-wider text-gray-500 border-b border-gray-150 dark:border-gray-800">
                                        <th class="p-4 font-bold">Class</th>
                                        <th class="p-4 font-bold">Total Campaigners</th>
                                        <th class="p-4 font-bold text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    <?php
                                        $classes_query = "SELECT class_name, COUNT(*) as count FROM receivers GROUP BY class_name ORDER BY class_name";
                                        $classes_result = $conn->query($classes_query);
                                        if($classes_result && $classes_result->num_rows > 0):
                                            while($row = $classes_result->fetch_assoc()):
                                    ?>
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40 transition-colors">
                                        <td class="p-4 font-bold text-gray-950 dark:text-white"><?php echo htmlspecialchars($row['class_name']); ?></td>
                                        <td class="p-4 text-gray-600 dark:text-gray-300"><?php echo $row['count']; ?> Campaigners</td>
                                        <td class="p-4 text-right">
                                            <button class="text-sky hover:text-sky/90 text-sm font-bold flex items-center gap-1.5 ml-auto"><i class="fa-solid fa-download"></i> CSV</button>
                                        </td>
                                    </tr>
                                    <?php 
                                            endwhile;
                                        else:
                                    ?>
                                    <tr>
                                        <td colspan="3" class="p-8 text-center text-gray-400 dark:text-gray-500">
                                            <i class="fa-solid fa-folder-open text-3xl mb-2 text-gray-300 dark:text-gray-700"></i>
                                            <p class="text-sm">No data available</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <div class="bg-indigo/5 dark:bg-indigo-950/20 rounded-2xl shadow-sm border border-indigo-200/40 p-6 mt-8">
                        <h3 class="text-lg font-bold text-indigo dark:text-peach mb-2 border-b border-indigo-100/50 pb-2 flex items-center gap-2">
                            <i class="fa-solid fa-flask"></i> Developer Test Campaigner
                        </h3>
                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">Create a dummy Campaigner account named "Developer" so you can log into the actual Campaigner dashboard page and test it.</p>
                        
                        <form action="developer.php" method="POST">
                            <input type="hidden" name="action" value="create_dev_receiver">
                            <button type="submit" class="bg-indigo hover:bg-indigo/90 text-white font-bold py-3 px-6 rounded-xl transition shadow-md shadow-indigo/10 flex items-center gap-2">
                                <i class="fa-solid fa-user-plus"></i> Create Test Campaigner Account
                            </button>
                        </form>
                    </div>
                    
                    <div class="bg-red-500/5 rounded-2xl shadow-sm border border-crimson/20 p-6 mt-8">
                        <h3 class="text-lg font-bold text-crimson mb-2 border-b border-crimson/10 pb-2 flex items-center gap-2">
                            <i class="fa-solid fa-triangle-exclamation"></i> Danger Zone: Reset Data
                        </h3>
                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">Warning: These actions will permanently delete data from the database. These actions cannot be undone.</p>
                        
                        <div class="flex flex-col sm:flex-row gap-4">
                            <form action="developer.php" method="POST" onsubmit="return confirm('Are you sure you want to delete ALL entered donations? This will keep the receivers safe.');">
                                <input type="hidden" name="action" value="clear_donations">
                                <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white font-bold py-3 px-6 rounded-xl transition shadow-md shadow-orange-500/20 flex items-center gap-2 w-full sm:w-auto">
                                    <i class="fa-solid fa-eraser"></i> Clear Donations Only
                                </button>
                            </form>
                            
                            <form action="developer.php" method="POST" onsubmit="return confirm('Are you absolutely sure you want to delete ALL receivers and ALL donations?');">
                                <input type="hidden" name="action" value="reset_receivers">
                                <button type="submit" class="bg-crimson hover:bg-crimson/90 text-white font-bold py-3 px-6 rounded-xl transition shadow-md shadow-crimson/10 flex items-center gap-2 w-full sm:w-auto">
                                    <i class="fa-solid fa-trash-can"></i> Reset ALL Data
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Receipt Settings Tab -->
                <div x-show="currentTab === 'receipt'" style="display: none;" x-data='{ 
                    settings: <?php echo $settings_json; ?> || {},
                    bgUrl: "uploads/receipt_template.jpg?" + new Date().getTime(),
                    fields: [
                        { id: "receipt_no", label: "Receipt No", defaultText: "MHB-2026-101" },
                        { id: "date", label: "Date", defaultText: "17 May 2026" },
                        { id: "donor_name", label: "Donor Name", defaultText: "MR. ABDUL RAHMAN" },
                        { id: "address", label: "Address", defaultText: "KOZHIKODE" },
                        { id: "amount", label: "Amount", defaultText: "&#8377; 1,000" },
                        { id: "receiver_name", label: "Campaigner Details", defaultText: "Collected by: MUHAMMED ALI | Class 3 | ID 123" },
                        { id: "plan", label: "Selecting Time", defaultText: "Plan: 100/Month" },
                        { id: "months_grid", label: "Selected Months Grid", defaultText: "Jun Jul Aug Sep Oct Nov..." }
                    ],
                    activeField: "receipt_no",
                    setting(field) {
                        this.settings[field.id] = this.settings[field.id] || {};
                        this.settings[field.id].x_pos = Number(this.settings[field.id].x_pos ?? 0);
                        this.settings[field.id].y_pos = Number(this.settings[field.id].y_pos ?? 0);
                        this.settings[field.id].font_size = Number(this.settings[field.id].font_size ?? 28);
                        this.settings[field.id].font_weight = String(this.settings[field.id].font_weight ?? "600");
                        this.settings[field.id].font_family = this.settings[field.id].font_family || "Poppins";
                        this.settings[field.id].align = this.settings[field.id].align || "left";
                        this.settings[field.id].color = this.settings[field.id].color || "#000000";
                        return this.settings[field.id];
                    },
                    nudge(field, dx, dy) {
                        const setting = this.setting(field);
                        setting.x_pos = Number(setting.x_pos || 0) + dx;
                        setting.y_pos = Number(setting.y_pos || 0) + dy;
                    },
                    applyPreset(type) {
                        const presets = {
                            clean: {
                                receipt_no: { x_pos: 150, y_pos: 520, font_size: 30, font_weight: "600", color: "#1f2937", align: "left", font_family: "Poppins" },
                                date: { x_pos: 720, y_pos: 520, font_size: 30, font_weight: "500", color: "#1f2937", align: "left", font_family: "Poppins" },
                                donor_name: { x_pos: 190, y_pos: 650, font_size: 38, font_weight: "600", color: "#111827", align: "left", font_family: "Poppins" },
                                address: { x_pos: 190, y_pos: 740, font_size: 34, font_weight: "400", color: "#374151", align: "left", font_family: "Poppins" },
                                amount: { x_pos: 190, y_pos: 830, font_size: 42, font_weight: "700", color: "#15803d", align: "left", font_family: "Poppins" },
                                receiver_name: { x_pos: 190, y_pos: 930, font_size: 28, font_weight: "600", color: "#0f4c81", align: "left", font_family: "Poppins" },
                                plan: { x_pos: 840, y_pos: 1070, font_size: 30, font_weight: "500", color: "#014dab", align: "left", font_family: "Poppins" },
                                months_grid: { x_pos: 840, y_pos: 1150, font_size: 22, font_weight: "600", color: "#00d400", align: "left", font_family: "Poppins" }
                            },
                            bold: {
                                receipt_no: { x_pos: 150, y_pos: 515, font_size: 34, font_weight: "700", color: "#1d4ed8", align: "left", font_family: "Poppins" },
                                date: { x_pos: 720, y_pos: 515, font_size: 32, font_weight: "600", color: "#1d4ed8", align: "left", font_family: "Poppins" },
                                donor_name: { x_pos: 160, y_pos: 640, font_size: 46, font_weight: "700", color: "#111827", align: "left", font_family: "Poppins" },
                                address: { x_pos: 160, y_pos: 742, font_size: 36, font_weight: "500", color: "#4b5563", align: "left", font_family: "Poppins" },
                                amount: { x_pos: 160, y_pos: 835, font_size: 56, font_weight: "800", color: "#16a34a", align: "left", font_family: "Poppins" },
                                receiver_name: { x_pos: 160, y_pos: 940, font_size: 30, font_weight: "700", color: "#0f4c81", align: "left", font_family: "Poppins" },
                                plan: { x_pos: 840, y_pos: 1070, font_size: 30, font_weight: "500", color: "#014dab", align: "left", font_family: "Poppins" },
                                months_grid: { x_pos: 840, y_pos: 1150, font_size: 22, font_weight: "600", color: "#00d400", align: "left", font_family: "Poppins" }
                            }
                        };
                        this.settings = JSON.parse(JSON.stringify(presets[type]));
                    },
                    isDragging: false,
                    draggedField: null,
                    startDrag(e, fieldId) {
                        this.isDragging = true;
                        this.draggedField = fieldId;
                        this.activeField = fieldId;
                        
                        const board = e.currentTarget.parentElement;
                        const rect = board.getBoundingClientRect();
                        
                        const scaleX = 1080 / rect.width;
                        const scaleY = 1350 / rect.height;
                        
                        const clickCanvasX = (e.clientX - rect.left) * scaleX;
                        const clickCanvasY = (e.clientY - rect.top) * scaleY;
                        
                        const currentX = Number(this.settings[fieldId]?.x_pos || 0);
                        const currentY = Number(this.settings[fieldId]?.y_pos || 0);
                        
                        const offsetX = clickCanvasX - currentX;
                        const offsetY = clickCanvasY - currentY;
                        
                        const onMouseMove = (moveEvent) => {
                            if (!this.isDragging || this.draggedField !== fieldId) return;
                            
                            const boardX = moveEvent.clientX - rect.left;
                            const boardY = moveEvent.clientY - rect.top;
                            
                            let newX = Math.round(boardX * scaleX - offsetX);
                            let newY = Math.round(boardY * scaleY - offsetY);
                            
                            newX = Math.max(0, Math.min(1080, newX));
                            newY = Math.max(0, Math.min(1350, newY));
                            
                            this.settings[fieldId] = this.settings[fieldId] || {};
                            this.settings[fieldId].x_pos = newX;
                            this.settings[fieldId].y_pos = newY;
                        };
                        
                        const onMouseUp = () => {
                            this.isDragging = false;
                            this.draggedField = null;
                            document.removeEventListener("mousemove", onMouseMove);
                            document.removeEventListener("mouseup", onMouseUp);
                        };
                        
                        document.addEventListener("mousemove", onMouseMove);
                        document.addEventListener("mouseup", onMouseUp);
                    }
                }'>
                    <?php if($message): ?>
                        <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-250 dark:border-emerald-800/30 text-mint px-4 py-3 rounded-xl relative mb-6 font-semibold text-sm flex items-center gap-2">
                            <i class="fa-solid fa-circle-check text-md"></i>
                            <span><?php echo $message; ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 mb-8">
                        <div class="flex items-center gap-3 mb-4 pb-2 border-b border-gray-100 dark:border-gray-800">
                            <div class="w-8 h-8 bg-sky/10 rounded-lg flex items-center justify-center text-sky">
                                <i class="fa-solid fa-upload"></i>
                            </div>
                            <h3 class="text-lg font-bold text-gray-950 dark:text-white">1. Upload Base Template</h3>
                        </div>
                        <form action="developer.php" method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row items-stretch sm:items-end gap-4">
                            <div class="flex-1">
                                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Upload Receipt Template (JPG only recommended)</label>
                                <input type="file" name="template_image" accept="image/*" required class="w-full text-sm border border-gray-250 dark:border-gray-700/80 rounded-xl p-2.5 bg-gray-50 dark:bg-gray-800 outline-none">
                            </div>
                            <button type="submit" class="bg-sky hover:bg-sky/90 text-white font-bold py-3 px-6 rounded-xl transition shadow-md shadow-sky/10">
                                Upload Template
                            </button>
                        </form>
                    </div>

                    <!-- Custom Font Manager -->
                    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 mb-8">
                        <div class="flex items-center gap-3 mb-6 pb-2 border-b border-gray-100 dark:border-gray-800">
                            <div class="w-8 h-8 bg-coral/10 rounded-lg flex items-center justify-center text-coral">
                                <i class="fa-solid fa-font"></i>
                            </div>
                            <h3 class="text-lg font-bold text-gray-950 dark:text-white">2. Cabinet & Custom Fonts Manager</h3>
                        </div>
                        
                        <div class="grid md:grid-cols-2 gap-8">
                            <!-- Upload Form -->
                            <form action="developer.php" method="POST" enctype="multipart/form-data" class="space-y-4">
                                <input type="hidden" name="action" value="upload_font">
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Font Family Name</label>
                                    <input type="text" name="font_family" required placeholder="e.g. Cabinet Grotesk" class="w-full text-sm border border-gray-250 dark:border-gray-700/80 rounded-xl p-3 bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-white outline-none focus:border-coral">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Font Weight Variant</label>
                                        <select name="font_weight" required class="w-full text-sm border border-gray-250 dark:border-gray-700/80 rounded-xl p-3 bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-white outline-none focus:border-coral">
                                            <option value="100">Thin (100)</option>
                                            <option value="200">Extra Light (200)</option>
                                            <option value="300">Light (300)</option>
                                            <option value="400" selected>Regular (400)</option>
                                            <option value="500">Medium (500)</option>
                                            <option value="600">Semi Bold (600)</option>
                                            <option value="700">Bold (700)</option>
                                            <option value="800">Extra Bold (800)</option>
                                            <option value="850">Cabinet Ultra (850)</option>
                                            <option value="900">Black (900)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Font File (.woff, .woff2, .ttf, .otf)</label>
                                        <input type="file" name="font_file" accept=".woff,.woff2,.ttf,.otf" required class="w-full text-sm border border-gray-250 dark:border-gray-700/80 rounded-xl p-2.5 bg-gray-50 dark:bg-gray-800 text-gray-500 outline-none">
                                    </div>
                                </div>
                                <button type="submit" class="bg-coral hover:bg-coral/90 text-white font-bold py-3 px-6 rounded-xl transition shadow-md shadow-coral/10 w-full flex items-center justify-center gap-2">
                                    <i class="fa-solid fa-cloud-arrow-up"></i> Upload and Register Font
                                </button>
                            </form>
                            
                            <!-- Active Fonts List -->
                            <div>
                                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-4">Registered Custom Fonts</label>
                                <?php if (empty($all_fonts_list)): ?>
                                    <div class="border border-dashed border-gray-200 dark:border-gray-850 rounded-2xl p-6 text-center text-gray-450 dark:text-gray-500">
                                        <i class="fa-solid fa-font-awesome text-3xl mb-2 text-gray-350 dark:text-gray-750 animate-pulse"></i>
                                        <p class="text-sm">No custom fonts uploaded yet.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="space-y-3 max-h-[260px] overflow-y-auto pr-1 custom-scrollbar">
                                        <?php foreach ($all_fonts_list as $f): ?>
                                            <div class="flex items-center justify-between p-3.5 bg-gray-50 dark:bg-gray-950 border border-gray-200/60 dark:border-gray-850 rounded-xl hover:border-coral/30 transition-all duration-200">
                                                <div>
                                                    <h4 class="font-semibold text-gray-900 dark:text-white" style="font-family: '<?php echo htmlspecialchars($f['font_family']); ?>'; font-weight: <?php echo htmlspecialchars($f['font_weight']); ?>;">
                                                        <?php echo htmlspecialchars($f['font_family']); ?> (W: <?php echo htmlspecialchars($f['font_weight']); ?>)
                                                    </h4>
                                                    <p class="text-xxs font-mono text-gray-400 dark:text-gray-500 mt-1"><?php echo htmlspecialchars(basename($f['file_path'])); ?></p>
                                                </div>
                                                <form action="developer.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this font?');">
                                                    <input type="hidden" name="action" value="delete_font">
                                                    <input type="hidden" name="font_id" value="<?php echo $f['id']; ?>">
                                                    <button type="submit" class="text-red-500 hover:text-red-600 dark:hover:text-red-400 p-2 hover:bg-red-500/10 rounded-lg transition duration-200">
                                                        <i class="fa-solid fa-trash-can"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="grid xl:grid-cols-[minmax(0&#8377;.2fr)_minmax(380px,0.8fr)] gap-8">
                        <!-- Live Preview Panel -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 overflow-hidden">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-gray-100 dark:border-gray-800">
                                <div>
                                    <h3 class="text-lg font-bold text-gray-950 dark:text-white flex items-center gap-2">
                                        <i class="fa-solid fa-display text-coral"></i> Exact Receipt Studio
                                    </h3>
                                    <p class="text-xs text-gray-400 mt-1">1080 x 1350 live board. <span class="text-coral font-bold flex items-center gap-1.5"><i class="fa-solid fa-arrow-pointer animate-bounce"></i> Click & drag texts with your mouse to place them easily!</span></p>
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" @click="applyPreset('clean')" class="text-xs bg-emerald-50 dark:bg-emerald-950/20 text-mint border border-emerald-250 dark:border-emerald-800/30 px-3.5 py-2 rounded-xl font-bold transition">Clean Preset</button>
                                    <button type="button" @click="applyPreset('bold')" class="text-xs bg-sky/10 text-sky border border-sky/20 px-3.5 py-2 rounded-xl font-bold transition">Bold Preset</button>
                                </div>
                            </div>
                            
                            <div class="overflow-auto bg-gray-100 dark:bg-gray-950/50 rounded-2xl border border-gray-200 dark:border-gray-800 p-6 max-h-[760px] custom-scrollbar">
                                <div class="relative bg-white shadow-2xl mx-auto origin-top-left" style="width:1080px;height:1350px;">
                                    <img :src="bgUrl" class="absolute inset-0 z-0 w-full h-full object-cover" onerror="this.src='mahabha-receipt-template.jpg'">
                                    <template x-for="field in fields" :key="field.id">
                                        <button type="button"
                                             @click="activeField = field.id"
                                             @mousedown.prevent="startDrag($event, field.id)"
                                             class="absolute z-10 text-left border border-transparent hover:border-coral hover:bg-coral/10 transition-colors select-none cursor-grab active:cursor-grabbing"
                                             :class="activeField === field.id ? 'outline outline-2 outline-coral bg-coral/5 shadow-lg' : ''"
                                             :style="`
                                                left: ${setting(field).x_pos}px; 
                                                top: ${setting(field).y_pos}px; 
                                                font-size: ${setting(field).font_size}px; 
                                                text-align: ${setting(field).align};
                                                color: ${setting(field).color};
                                                font-family: '${setting(field).font_family}', sans-serif;
                                                font-weight: ${setting(field).font_weight};
                                                line-height: 1;
                                                white-space: nowrap;
                                                transform: ${(setting(field).align === 'center' ? 'translateX(-50%)' : (setting(field).align === 'right' ? 'translateX(-100%)' : 'none'))};
                                             `"
                                             x-text="field.defaultText">
                                        </button>
                                    </template>
                                    <div class="absolute right-4 bottom-4 bg-black/70 backdrop-blur-md text-white text-xs rounded-xl px-3 py-2 font-mono">1080 x 1350 Output</div>
                                </div>
                            </div>
                        </div>

                        <!-- Settings Controls -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 h-fit">
                            <div class="flex items-center gap-3 mb-4 pb-2 border-b border-gray-100 dark:border-gray-800">
                                <div class="w-8 h-8 bg-coral/10 rounded-lg flex items-center justify-center text-coral">
                                    <i class="fa-solid fa-sliders"></i>
                                </div>
                                <h3 class="text-lg font-bold text-gray-950 dark:text-white">2. Text Placement Settings</h3>
                            </div>
                            
                            <form action="developer.php" method="POST">
                                <input type="hidden" name="action" value="update_receipt_settings">
                                
                                <div class="space-y-6 max-h-[600px] overflow-y-auto pr-2 custom-scrollbar">
                                    <template x-for="field in fields" :key="field.id">
                                        <div class="bg-gray-50 dark:bg-gray-950 p-4 rounded-2xl border border-gray-200/60 dark:border-gray-800 transition-all duration-200" :class="activeField === field.id ? 'ring-2 ring-coral/20 border-coral/30 dark:border-coral/20' : ''">
                                            <div class="flex items-center justify-between mb-4 border-b border-gray-200/40 dark:border-gray-850 pb-2">
                                                <h4 class="font-bold text-indigo dark:text-peach text-sm" x-text="field.label"></h4>
                                                <button type="button" @click="activeField = field.id" class="text-xs px-2.5 py-1 rounded-lg border font-semibold transition" :class="activeField === field.id ? 'bg-coral text-white border-coral shadow-sm shadow-coral/15' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border-gray-200 dark:border-gray-700'">Active Selection</button>
                                            </div>
                                            
                                            <div class="space-y-4 mb-4">
                                                <div>
                                                    <div class="flex items-center justify-between gap-3 mb-2">
                                                        <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Move X</label>
                                                        <input type="number" :name="`${field.id}_x`" x-model.number="setting(field).x_pos" class="w-24 border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-3 text-sm font-bold bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @input="$forceUpdate()">
                                                    </div>
                                                    <input type="range" min="0" max="1080" step="1" x-model.number="setting(field).x_pos" class="w-full accent-coral" @input="$forceUpdate()">
                                                </div>
                                                <div>
                                                    <div class="flex items-center justify-between gap-3 mb-2">
                                                        <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Move Y</label>
                                                        <input type="number" :name="`${field.id}_y`" x-model.number="setting(field).y_pos" class="w-24 border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-3 text-sm font-bold bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @input="$forceUpdate()">
                                                    </div>
                                                    <input type="range" min="0" max="1350" step="1" x-model.number="setting(field).y_pos" class="w-full accent-coral" @input="$forceUpdate()">
                                                </div>
                                                <div>
                                                    <div class="flex items-center justify-between gap-3 mb-2">
                                                        <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Text Size</label>
                                                        <input type="number" :name="`${field.id}_size`" x-model.number="setting(field).font_size" class="w-24 border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-3 text-sm font-bold bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @input="$forceUpdate()">
                                                    </div>
                                                    <input type="range" min="10" max="90" step="1" x-model.number="setting(field).font_size" class="w-full accent-coral" @input="$forceUpdate()">
                                                </div>
                                            </div>
                                            
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                                                <div>
                                                    <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-1.5">Weight</label>
                                                    <select :name="`${field.id}_weight`" x-model="setting(field).font_weight" class="w-full border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @change="$forceUpdate()">
                                                        <option value="100">Thin (100)</option>
                                                        <option value="200">Extra Light (200)</option>
                                                        <option value="300">Light (300)</option>
                                                        <option value="400">Regular (400)</option>
                                                        <option value="500">Medium (500)</option>
                                                        <option value="600">Semi Bold (600)</option>
                                                        <option value="700">Bold (700)</option>
                                                        <option value="800">Extra Bold (800)</option>
                                                        <option value="850">Cabinet Ultra (850)</option>
                                                        <option value="900">Black (900)</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-1.5">Family</label>
                                                    <select :name="`${field.id}_family`" x-model="setting(field).font_family" class="w-full border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @change="$forceUpdate()">
                                                        <option value="Poppins">Poppins</option>
                                                        <option value="Outfit">Outfit</option>
                                                        <option value="Inter">Inter</option>
                                                        <option value="Arial">Arial</option>
                                                        <option value="Georgia">Georgia</option>
                                                        <?php 
                                                        $unique_families = [];
                                                        foreach ($uploaded_fonts as $uf) {
                                                            if (!in_array($uf['font_family'], $unique_families)) {
                                                                $unique_families[] = $uf['font_family'];
                                                                echo '<option value="' . htmlspecialchars($uf['font_family']) . '">' . htmlspecialchars($uf['font_family']) . '</option>';
                                                            }
                                                        }
                                                        ?>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                <div>
                                                    <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-1.5">Text Color</label>
                                                    <input type="color" :name="`${field.id}_color`" x-model="setting(field).color" class="w-full h-10 border border-gray-200 dark:border-gray-700 rounded-xl p-1 bg-white dark:bg-gray-900 cursor-pointer" @input="$forceUpdate()">
                                                </div>
                                                <div>
                                                    <label class="block text-xxs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-1.5">Text Align</label>
                                                    <select :name="`${field.id}_align`" x-model="setting(field).align" class="w-full border border-gray-200 dark:border-gray-700 rounded-xl py-2 px-3 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-white outline-none focus:border-coral" @change="$forceUpdate()">
                                                        <option value="left">Left</option>
                                                        <option value="center">Center</option>
                                                        <option value="right">Right</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <!-- Studio Visual Nudge Pads -->
                                            <div class="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-gray-200/40 dark:border-gray-850">
                                                <button type="button" @click="nudge(field, 0, -1)" class="border border-gray-200 dark:border-gray-700 rounded-xl py-2 text-xs font-bold bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:border-coral transition flex items-center justify-center gap-1"><i class="fa-solid fa-arrow-up text-xxs"></i> Nudge Up</button>
                                                <button type="button" @click="nudge(field, -1, 0)" class="border border-gray-200 dark:border-gray-700 rounded-xl py-2 text-xs font-bold bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:border-coral transition flex items-center justify-center gap-1"><i class="fa-solid fa-arrow-left text-xxs"></i> Left</button>
                                                <button type="button" @click="nudge(field, 1, 0)" class="border border-gray-200 dark:border-gray-700 rounded-xl py-2 text-xs font-bold bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:border-coral transition flex items-center justify-center gap-1">Right <i class="fa-solid fa-arrow-right text-xxs"></i></button>
                                                <button type="button" @click="nudge(field, 0, 1)" class="border border-gray-200 dark:border-gray-700 rounded-xl py-2 text-xs font-bold bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:border-coral transition flex items-center justify-center gap-1 col-span-3"><i class="fa-solid fa-arrow-down text-xxs"></i> Nudge Down</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                
                                <button type="submit" class="mt-6 bg-gradient-to-r from-coral to-magenta hover:from-magenta hover:to-coral text-white font-bold py-3.5 px-4 rounded-xl w-full shadow-lg shadow-magenta/15 transition flex justify-center items-center gap-2">
                                    <i class="fa-solid fa-floppy-disk text-lg"></i> Save Layout Settings
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- CLASS DASHBOARD TAB -->
                <div x-show="currentTab === 'class_dashboard'" x-transition style="display: none;">
                    <div class="flex flex-col mb-8 px-2">
                        <h2 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white">Class Dashboards</h2>
                        <p class="text-sm md:text-base text-gray-500 dark:text-gray-400 mt-2">Quickly jump into any class dashboard to view its campaigners and donations.</p>
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 pb-8">
                        <?php if (empty($classes)): ?>
                            <div class="col-span-full text-center py-10 bg-white dark:bg-gray-900 rounded-xl border border-gray-100 dark:border-gray-800">
                                <p class="text-gray-500 dark:text-gray-400">No classes found.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($classes as $c): ?>
                                <div class="group relative bg-white dark:bg-gray-900 rounded-3xl p-6 flex flex-col justify-between border border-gray-100/80 dark:border-gray-800/80 shadow-md hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 overflow-hidden cursor-pointer" onclick="window.open('dashboard-class.php?class=<?php echo urlencode($c); ?>', '_blank')">
                                    <!-- Decorative Background Blobs -->
                                    <div class="absolute -right-6 -top-6 w-28 h-28 bg-gradient-to-br from-skyblue/80 to-white dark:from-indigo/20 dark:to-transparent rounded-full blur-2xl group-hover:scale-150 transition-transform duration-500 z-0"></div>
                                    <div class="absolute -left-6 -bottom-6 w-24 h-24 bg-gradient-to-tr from-skyblue/80 to-white dark:from-indigo/20 dark:to-transparent rounded-full blur-xl group-hover:scale-150 transition-transform duration-500 z-0"></div>
                                    
                                    <div class="relative z-10">
                                        <div class="flex items-center justify-between mb-6">
                                            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-indigo to-royalblue text-white shadow-lg shadow-indigo/30 flex items-center justify-center transform group-hover:rotate-6 transition-transform duration-300">
                                                <i class="fa-solid fa-users text-2xl"></i>
                                            </div>
                                            <div class="bg-skyblue dark:bg-indigo/20 text-indigo dark:text-coral text-[10px] uppercase tracking-wider font-extrabold px-3 py-1.5 rounded-full border border-gray-200 dark:border-gray-700/50 group-hover:bg-indigo group-hover:text-white transition-colors shadow-sm">
                                                Dashboard
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <h3 class="font-black text-gray-900 dark:text-white text-3xl tracking-tight"><?php echo htmlspecialchars($c); ?></h3>
                                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-2 font-medium">Manage class operations</p>
                                        </div>
                                    </div>
                                    
                                    <div class="relative z-10 pt-5 border-t border-gray-100/80 dark:border-gray-800/80 flex items-center justify-between text-indigo dark:text-coral font-bold group-hover:text-royalblue dark:group-hover:text-peach transition-colors">
                                        <span class="text-base">Open Dashboard</span>
                                        <div class="w-10 h-10 rounded-full bg-skyblue dark:bg-gray-800 flex items-center justify-center group-hover:bg-indigo group-hover:text-white transition-colors shadow-sm">
                                            <i class="fa-solid fa-arrow-right text-sm"></i>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- UI Tab -->
                <div x-show="currentTab === 'ui'" style="display: none;" x-transition>
                    <div class="grid lg:grid-cols-2 gap-8">
                        <!-- Scrolling Banner Card -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6">
                            <div class="flex items-center gap-3 mb-4 pb-2 border-b border-gray-100 dark:border-gray-800">
                                <div class="w-8 h-8 bg-indigo/10 rounded-lg flex items-center justify-center text-indigo dark:text-peach">
                                    <i class="fa-solid fa-film"></i>
                                </div>
                                <h3 class="text-lg font-bold text-gray-950 dark:text-white">Banners & Media Settings</h3>
                            </div>
                            
                            <div class="mb-6">
                                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Scrolling Notice Banner text</label>
                                <textarea class="w-full border border-gray-200 dark:border-gray-700 rounded-xl p-3 text-sm h-24 bg-gray-50 dark:bg-gray-900 text-gray-950 dark:text-white focus:border-coral outline-none transition" placeholder="Enter custom alert text scrolling on the landing page..."></textarea>
                            </div>

                            <div class="mb-6">
                                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Upload Promo Video</label>
                                <input type="file" accept="video/*" class="w-full text-sm border border-gray-200 dark:border-gray-700 rounded-xl p-3 bg-gray-50 dark:bg-gray-900 text-gray-500 outline-none">
                                <p class="text-xs text-gray-400 mt-2">Will be played automatically on the landing and registration panels.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">Upload Bottom Carousel Banners</label>
                                <input type="file" accept="image/*" multiple class="w-full text-sm border border-gray-200 dark:border-gray-700 rounded-xl p-3 bg-gray-50 dark:bg-gray-900 text-gray-500 outline-none">
                                <p class="text-xs text-gray-400 mt-2">Multiple images can be selected at once.</p>
                            </div>
                        </div>

                        <!-- Brand Logo Card -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-200/60 dark:border-gray-800 p-6 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center gap-3 mb-4 pb-2 border-b border-gray-100 dark:border-gray-800">
                                    <div class="w-8 h-8 bg-magenta/10 rounded-lg flex items-center justify-center text-magenta dark:text-peach">
                                        <i class="fa-solid fa-crown"></i>
                                    </div>
                                    <h3 class="text-lg font-bold text-gray-950 dark:text-white">Branding & Crescent Animation</h3>
                                </div>
                                
                                <div class="mb-6">
                                    <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">AL MAHABAH App Logo Upload</label>
                                    <input type="file" accept="image/*" class="w-full text-sm border border-gray-200 dark:border-gray-700 rounded-xl p-3 bg-gray-50 dark:bg-gray-900 text-gray-500 outline-none">
                                    
                                    <div class="mt-4 bg-gradient-to-br from-indigo to-indigo-950 p-6 text-center rounded-2xl border border-indigo-800/30 shadow-inner">
                                        <span class="text-2xl font-black bg-gradient-to-r from-cream via-peach to-apricot bg-clip-text text-transparent tracking-widest uppercase">AL MAHABAH Logo</span>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">App Landing Loader Animation</label>
                                    <select class="w-full border border-gray-200 dark:border-gray-700 rounded-xl p-3 text-sm bg-white dark:bg-gray-900 text-gray-950 dark:text-white outline-none focus:border-coral">
                                        <option>Fade In Logo Sequence</option>
                                        <option>Pulse Crescent Animation</option>
                                        <option>Spinning Islamic crescent</option>
                                    </select>
                                </div>
                            </div>
                            
                            <button class="mt-8 bg-gradient-to-r from-indigo to-magenta hover:from-magenta hover:to-indigo text-white font-bold py-3.5 rounded-xl transition w-full shadow-lg shadow-indigo-500/10">
                                Apply Custom UI & Banners
                            </button>
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

</body>
</html>


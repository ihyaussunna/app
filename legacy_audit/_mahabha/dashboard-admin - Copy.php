<?php require_once 'config.php'; 
if (!function_exists('js_str')) {
    function js_str($val) {
        $json = json_encode((string)$val, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$json) {
            $json = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)$val));
        }
        return $json ?: '""';
    }
} 
// Ensure phone column exists for campaigners
$conn->query("ALTER TABLE receivers ADD COLUMN IF NOT EXISTS phone VARCHAR(20) DEFAULT NULL");
// Fetch uploaded fonts for dynamic @font-face rules
$uploaded_fonts = [];
$fonts_res = $conn->query("SELECT DISTINCT font_family, font_weight, file_path FROM uploaded_fonts");
if ($fonts_res) {
    while ($f = $fonts_res->fetch_assoc()) {
        $uploaded_fonts[] = $f;
    }
}

// Fetch receipt settings
$receipt_settings = [];
$receipt_settings_query = $conn->query("SELECT * FROM receipt_settings");
if ($receipt_settings_query) {
    while($row = $receipt_settings_query->fetch_assoc()) {
        $receipt_settings[$row['key_name']] = $row;
    }
}

// Fetch daily collection for the last 30 days
$chart_labels = [];
$chart_received = [];
$chart_pending = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart_labels[$d] = date('d M', strtotime($d));
    $chart_received[$d] = 0;
    $chart_pending[$d] = 0;
}
$chart_query = $conn->query("
    SELECT DATE(created_at) as cdate, is_verified, SUM(amount) as total 
    FROM donations 
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) 
    GROUP BY cdate, is_verified
");
if($chart_query) {
    while($row = $chart_query->fetch_assoc()) {
        $cdate = $row['cdate'];
        if(isset($chart_received[$cdate])) {
            if($row['is_verified'] == 1) $chart_received[$cdate] = (float)$row['total'];
            else $chart_pending[$cdate] = (float)$row['total'];
        }
    }
}
$chart_labels_json = json_encode(array_values($chart_labels));
$chart_received_json = json_encode(array_values($chart_received));
$chart_pending_json = json_encode(array_values($chart_pending));

// Fetch Dashboard Stats
$total_collection_result = $conn->query("SELECT SUM(amount) as total FROM donations");
$total_collection = $total_collection_result->fetch_assoc()['total'] ?? 0;

$total_students_result = $conn->query("SELECT COUNT(*) as total FROM receivers");
$total_students = $total_students_result->fetch_assoc()['total'] ?? 0;

$today_entry_result = $conn->query("SELECT SUM(amount) as total FROM donations WHERE DATE(created_at) = CURDATE()");
$today_entry = $today_entry_result->fetch_assoc()['total'] ?? 0;

$total_donors_result = $conn->query("SELECT COUNT(id) as total FROM donations");
$total_donors_count = $total_donors_result->fetch_assoc()['total'] ?? 0;

$top_class_result = $conn->query("SELECT r.class_name, SUM(d.amount) as total FROM receivers r JOIN donations d ON r.id = d.receiver_id GROUP BY r.class_name ORDER BY total DESC LIMIT 1");
$top_class = $top_class_result->num_rows > 0 ? $top_class_result->fetch_assoc()['class_name'] : '-';

$classes_query = $conn->query("SELECT DISTINCT class_name FROM receivers ORDER BY class_name");
$classes = [];
if($classes_query) {
    while($row = $classes_query->fetch_assoc()) {
        $classes[] = $row['class_name'];
    }
}

$recent_activity_for_pdf = [];
$recent_activity_query = $conn->query("SELECT d.donor_name, d.amount, d.created_at, r.name as receiver_name, r.class_name FROM donations d JOIN receivers r ON d.receiver_id = r.id ORDER BY d.created_at DESC LIMIT 10");
if ($recent_activity_query) {
    while($row = $recent_activity_query->fetch_assoc()) {
        $recent_activity_for_pdf[] = $row;
    }
}

$class_rank_map = [];
$class_rank_result = $conn->query("
    SELECT id, class_name, collected, 
           @class_rank := IF(@current_class = class_name, @class_rank + 1, 1) AS class_rank,
           @current_class := class_name
    FROM (
        SELECT r.id, r.class_name, COALESCE(SUM(d.amount), 0) AS collected
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id
        GROUP BY r.id
        ORDER BY r.class_name, collected DESC, r.name
    ) ranked, (SELECT @class_rank := 0, @current_class := '') vars
");
if ($class_rank_result) {
    while($row = $class_rank_result->fetch_assoc()) {
        $class_rank_map[$row['id']] = $row['class_rank'];
    }
}
?>
<!DOCTYPE html>
<html lang="en" x-data="{ sidebarOpen: false, currentTab: localStorage.getItem('adminCurrentTab') || 'overview', darkMode: false }" x-init="$watch('currentTab', val => localStorage.setItem('adminCurrentTab', val))" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | AL MAHABAH</title>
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
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" crossorigin="anonymous"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js" crossorigin="anonymous"></script>
    <!-- Export Libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js" crossorigin="anonymous"></script>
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
</head>
<body class="bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100 transition-colors duration-300 antialiased font-sans">

    <div class="flex h-screen overflow-hidden">
        
        <!-- Mobile sidebar backdrop -->
        <div x-show="sidebarOpen" class="fixed inset-0 z-40 transition-opacity bg-black bg-opacity-50 lg:hidden" @click="sidebarOpen = false" x-transition:enter="transition-opacity ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

        <!-- Sidebar -->
        <div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'" class="fixed inset-y-0 left-0 z-50 w-64 overflow-y-auto transition duration-300 transform bg-indigo lg:translate-x-0 lg:static lg:inset-0 text-white shadow-2xl flex flex-col border-r border-indigo-800/30">
            <!-- Brand / Logo -->
            <div class="flex items-center justify-center py-6 border-b border-indigo-800/20">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-lg overflow-hidden border border-indigo-800/10 p-1">
                        <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                    </div>
                    <span class="text-2xl font-extrabold tracking-wider bg-gradient-to-r from-cream via-peach to-apricot bg-clip-text text-transparent">AL MAHABAH</span>
                </div>
            </div>

            <!-- Admin Profile Section -->
            <div class="mt-6 px-6 text-center">
                <div class="relative inline-block">
                    <img :src="'https://ui-avatars.com/api/?name=Admin+Console&background=9A004B&color=fff'" class="w-16 h-16 rounded-full mx-auto border-3 border-indigo-400/50 shadow-xl transition-transform duration-300 hover:scale-105">
                    <span class="absolute bottom-0 right-0 block h-4 w-4 rounded-full ring-2 ring-indigo bg-mint"></span>
                </div>
                <h3 class="font-bold text-md text-cream mt-2">Admin Portal</h3>
                <p class="text-indigo-200 text-xs">Super Admin</p>
            </div>

            <!-- Navigation Items -->
            <nav class="mt-8 px-4 flex-grow space-y-1.5">
                <a @click="currentTab = 'overview'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'overview', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'overview'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-chart-pie w-6 text-lg" :class="currentTab === 'overview' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Analytics</span>
                </a>
                <a @click="currentTab = 'donations'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'donations', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'donations'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-indian-rupee-sign w-6 text-lg" :class="currentTab === 'donations' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Donation Entries</span>
                </a>
                <a @click="currentTab = 'verify'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'verify', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'verify'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-check-double w-6 text-lg" :class="currentTab === 'verify' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Verify Physical</span>
                </a>
                <a @click="currentTab = 'students'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'students', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'students'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-users w-6 text-lg" :class="currentTab === 'students' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Manage Campaigners</span>
                </a>
                <a @click="currentTab = 'student_stats'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'student_stats', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'student_stats'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-chart-bar w-6 text-lg" :class="currentTab === 'student_stats' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Campaigners Stats</span>
                </a>
                <a @click="currentTab = 'donors'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'donors', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'donors'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-address-book w-6 text-lg" :class="currentTab === 'donors' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Donors Directory</span>
                </a>
                <a @click="currentTab = 'class_rankings'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'class_rankings', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'class_rankings'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-ranking-star w-6 text-lg" :class="currentTab === 'class_rankings' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Class Rankings</span>
                </a>
                <a @click="currentTab = 'class_collections'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'class_collections', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'class_collections'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-hand-holding-dollar w-6 text-lg" :class="currentTab === 'class_collections' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Class Collections</span>
                </a>
                <a @click="currentTab = 'class_dashboard'; sidebarOpen = false" 
                   :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'class_dashboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'class_dashboard'}" 
                   class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-laptop-code w-6 text-lg" :class="currentTab === 'class_dashboard' ? 'text-coral' : 'text-indigo-200'"></i>
                    <span class="mx-2 text-sm">Class Dashboard</span>
                </a>
            </nav>

            <!-- Sidebar Footer / Developer Tools Link -->
            <div class="p-4 border-t border-indigo-800/30 bg-indigo-950/20">
                <a href="developer.php" class="flex items-center px-4 py-2.5 rounded-lg text-sm text-indigo-200 hover:text-white hover:bg-white/5 transition-all">
                    <i class="fa-solid fa-code w-6 text-md text-coral"></i>
                    <span class="mx-2 font-semibold">Developer Tools</span>
                </a>
                <a href="index.php" class="flex items-center px-4 py-2 mt-1 rounded-lg text-sm text-indigo-300 hover:text-white hover:bg-red-500/10 transition-all">
                    <i class="fa-solid fa-right-from-bracket w-6 text-md text-crimson"></i>
                    <span class="mx-2">Logout</span>
                </a>
            </div>
        </div>

        <!-- Main Content Page Wrapper -->
        <div class="flex-1 flex flex-col min-w-0 overflow-y-auto bg-gray-50 dark:bg-gray-950 transition-colors duration-300">
            
            <!-- Top Header -->
            <header class="bg-white dark:bg-gray-900 border-b border-gray-200/80 dark:border-gray-800/50 px-6 py-4 flex justify-between items-center sticky top-0 z-40 transition-colors">
                <!-- Left: Burger Menu and Title -->
                <div class="flex items-center gap-4">
                    <button @click="sidebarOpen = true" class="text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-white focus:outline-none lg:hidden">
                        <i class="fa-solid fa-bars text-xl"></i>
                    </button>
                    <h1 class="text-xl font-extrabold text-gray-950 dark:text-white tracking-tight" x-text="
                        currentTab === 'overview' ? 'Dashboard Analytics' :
                        currentTab === 'donations' ? 'Donation Entries' :
                        currentTab === 'verify' ? 'Physical Collections Verification' :
                        currentTab === 'students' ? 'Manage Campaigners Data' :
                        currentTab === 'student_stats' ? 'Campaigners Statistics' :
                        'Donors Directory'
                    "></h1>
                </div>

                <!-- Right: Actions & Theme Toggler -->
                <div class="flex items-center gap-4">
                    <!-- Theme Toggler -->
                    <button @click="darkMode = !darkMode" class="p-2.5 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 transition shadow-inner">
                        <i class="fa-solid text-md" :class="darkMode ? 'fa-sun text-peach' : 'fa-moon text-indigo'"></i>
                    </button>
                    
                    <!-- Quick Profile Badge -->
                    <div class="hidden sm:flex items-center gap-3 px-3 py-1.5 rounded-full bg-gray-50 dark:bg-gray-800 border border-gray-150 dark:border-gray-700/50">
                        <div class="w-8 h-8 rounded-full bg-indigo/10 flex items-center justify-center text-indigo dark:text-coral font-bold text-sm">
                            A
                        </div>
                        <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Admin</span>
                    </div>
                </div>
            </header>

            <!-- Main Content Panel -->
            <main class="p-4 sm:p-6 md:p-8 flex-grow min-w-0 overflow-x-hidden">
                
                <!-- OVERVIEW TAB -->
                <div x-show="currentTab === 'overview'" x-transition>
                    <div class="flex justify-between items-center mb-8">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Dashboard Analytics</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Welcome back, Admin. Here is what's happening today.</p>
                        </div>
                        <button onclick="downloadOverviewPdf()" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 font-bold py-2 px-4 rounded-lg shadow-sm transition text-sm flex items-center gap-2">
                            <i class="fa-solid fa-download"></i> Export PDF
                        </button>
                    </div>

                    <!-- Top Stats (Redesigned with Premium 11-Color Palette & Dark Mode compatibility) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-6 mb-8">
                        <!-- Stat Card 1: Total Collection -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-mint text-white rounded-xl flex items-center justify-center shadow-md">
                                    <i class="fa-solid fa-indian-rupee-sign text-lg"></i>
                                </div>
                                <span class="text-xs font-bold text-mint bg-mint/10 dark:bg-mint/20 px-2.5 py-1 rounded-full">+12%</span>
                            </div>
                            <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Total Collection</p>
                            <h3 class="text-2xl font-black text-gray-950 dark:text-white">&#8377; <?php echo number_format($total_collection, 2); ?></h3>
                        </div>
                        <!-- Stat Card 2: Total Students -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-sky text-white rounded-xl flex items-center justify-center shadow-md">
                                    <i class="fa-solid fa-users text-lg"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Total Students</p>
                            <h3 class="text-2xl font-black text-gray-950 dark:text-white"><?php echo number_format($total_students); ?></h3>
                        </div>
                        <!-- Stat Card: Total Donors -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-indigo text-white rounded-xl flex items-center justify-center shadow-md">
                                    <i class="fa-solid fa-hand-holding-heart text-lg"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Total Donors</p>
                            <h3 class="text-2xl font-black text-gray-950 dark:text-white"><?php echo number_format($total_donors_count); ?></h3>
                        </div>
                        <!-- Stat Card 3: Today's Entry -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-crimson text-white rounded-xl flex items-center justify-center shadow-md">
                                    <i class="fa-solid fa-money-bill-wave text-lg"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Today's Entry</p>
                            <h3 class="text-2xl font-black text-gray-950 dark:text-white">&#8377; <?php echo number_format($today_entry, 2); ?></h3>
                        </div>
                        <!-- Stat Card 4: Top Class -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-apricot text-white rounded-xl flex items-center justify-center shadow-md">
                                    <i class="fa-solid fa-award text-lg"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Top Class</p>
                            <h3 class="text-2xl font-black text-gray-950 dark:text-white"><?php echo htmlspecialchars($top_class); ?></h3>
                        </div>
                    </div>

                    <!-- Charts Area -->
                    <div class="grid lg:grid-cols-3 gap-6 mb-8">
                        <!-- Chart Card -->
                        <div class="lg:col-span-2 bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-150 dark:border-gray-800/80 p-6">
                            <div class="flex justify-between items-center mb-2">
                                <h3 class="text-lg font-bold text-gray-950 dark:text-white">Daily Collection Detailed View</h3>
                                <div class="text-xs font-semibold bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 px-3 py-1.5 rounded-lg">Last 30 Days</div>
                            </div>
                            <div class="flex justify-end items-center mb-6 gap-4 text-sm font-medium">
                                <div class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full bg-[#20c997]"></span><span class="text-gray-600 dark:text-gray-400">Received</span></div>
                                <div class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full bg-[#ffc107]"></span><span class="text-gray-600 dark:text-gray-400">Pending</span></div>
                            </div>
                            <div style="position: relative; height: 300px; width: 100%;">
                                <canvas id="collectionChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Recent Activity Card -->
                        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-150 dark:border-gray-800/80 p-6">
                            <h3 class="text-lg font-bold text-gray-950 dark:text-white mb-6">Recent Activity Log</h3>
                            <div class="space-y-6 relative before:absolute before:inset-0 before:ml-5 before:-translate-x-px md:before:mx-auto md:before:translate-x-0 before:h-full before:w-0.5 before:bg-gradient-to-b before:from-transparent before:via-gray-200 dark:before:via-gray-800 before:to-transparent">
                                <?php
                                $recent_donations = $conn->query("SELECT d.*, r.name as receiver_name, r.class_name FROM donations d JOIN receivers r ON d.receiver_id = r.id ORDER BY d.created_at DESC LIMIT 5");
                                if ($recent_donations && $recent_donations->num_rows > 0):
                                    while($donation = $recent_donations->fetch_assoc()):
                                ?>
                                <div class="relative flex items-center justify-between md:justify-normal md:odd:flex-row-reverse group is-active">
                                    <div class="flex items-center justify-center w-10 h-10 rounded-full border-4 border-white dark:border-gray-950 bg-blue-100 dark:bg-indigo/30 text-royalblue dark:text-sky shadow shrink-0 md:order-1 md:group-odd:-translate-x-1/2 md:group-even:translate-x-1/2 z-10">
                                        <i class="fa-solid fa-indian-rupee-sign text-sm"></i>
                                    </div>
                                    <div class="w-[calc(100%-4rem)] md:w-[calc(50%-2.5rem)] bg-white dark:bg-gray-900/50 p-4 rounded-xl border border-gray-100 dark:border-gray-800/60 shadow-sm">
                                        <div class="flex items-center justify-between mb-1">
                                            <div class="font-bold text-gray-950 dark:text-white">&#8377;<?php echo number_format($donation['amount'], 2); ?></div>
                                            <time class="text-xs font-medium text-gray-500 dark:text-gray-400"><?php echo date('M d, g:i a', strtotime($donation['created_at'])); ?></time>
                                        </div>
                                        <div class="text-sm text-gray-600 dark:text-gray-300">From <b><?php echo htmlspecialchars($donation['donor_name']); ?></b></div>
                                        <div class="text-xs text-gray-400 dark:text-gray-450 mt-1">Collected by <?php echo htmlspecialchars($donation['receiver_name'] . ' (' . $donation['class_name'] . ')'); ?></div>
                                    </div>
                                </div>
                                <?php 
                                    endwhile;
                                else:
                                ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i class="fa-solid fa-clock-rotate-left text-3xl mb-3 text-gray-300"></i>
                                    <p class="text-sm">No recent activity found.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- DONATION ENTRIES TAB -->
                <?php
                // Pre-process New vs Renew types
                $all_donations_chrono = $conn->query("
                    SELECT id, donor_name, donor_phone, donor_whatsapp 
                    FROM donations 
                    ORDER BY created_at ASC, id ASC
                ");
                $seen_donors = [];
                $donation_types = [];
                if ($all_donations_chrono) {
                    while ($row = $all_donations_chrono->fetch_assoc()) {
                        $dkey = strtolower(trim((string)$row['donor_name'])) . '_' . preg_replace('/\D+/', '', (string)(($row['donor_whatsapp'] ?: $row['donor_phone']) ?? ''));
                        if (!isset($seen_donors[$dkey])) {
                            $seen_donors[$dkey] = true;
                            $donation_types[$row['id']] = 'new';
                        } else {
                            $donation_types[$row['id']] = 'renew';
                        }
                    }
                }

                $donation_entries = $conn->query("
                    SELECT d.*, r.name as receiver_name, r.class_name 
                    FROM donations d 
                    JOIN receivers r ON d.receiver_id = r.id 
                    ORDER BY d.created_at DESC
                ");
                $js_donations = [];
                if ($donation_entries && $donation_entries->num_rows > 0) {
                    while ($d = $donation_entries->fetch_assoc()) {
                        $type = $donation_types[$d['id']] ?? 'new';
                        $search_blob = strtolower($d['receipt_no'].' '.$d['donor_name'].' '.$d['donor_phone'].' '.$d['donor_whatsapp'].' '.$d['receiver_name'].' '.$d['class_name']);
                        $js_donations[] = [
                            'id' => (int)$d['id'],
                            'receipt_no' => $d['receipt_no'],
                            'date' => date('d M Y', strtotime($d['created_at'])),
                            'donor_name' => $d['donor_name'],
                            'donor_phone' => $d['donor_phone'] ?: '',
                            'donor_whatsapp' => $d['donor_whatsapp'] ?: '',
                            'receiver_name' => $d['receiver_name'],
                            'class_name' => $d['class_name'],
                            'amount' => (float)$d['amount'],
                            'is_verified' => (int)$d['is_verified'],
                            'type' => $type,
                            'month_abbr' => date('M', strtotime($d['created_at'])),
                            'search_blob' => $search_blob
                        ];
                    }
                }
                ?>
                <div x-show="currentTab === 'donations'" x-transition style="display: none;"
                     x-data="{ 
                         searchQuery: '', 
                         selectedClass: 'All Classes', 
                         status: 'All', 
                         selectedMonth: 'All Months',
                         entryType: 'All',
                         allDonations: <?php echo htmlspecialchars(json_encode($js_donations), ENT_QUOTES, 'UTF-8'); ?>,
                         get filteredDonations() {
                             return this.allDonations.filter(d => {
                                 const matchesClass = (this.selectedClass === 'All Classes' || d.class_name === this.selectedClass);
                                 const matchesStatus = (this.status === 'All' || (this.status === 'Verified' && d.is_verified === 1) || (this.status === 'Pending' && d.is_verified === 0));
                                 const matchesMonth = (this.selectedMonth === 'All Months' || d.month_abbr === this.selectedMonth);
                                 const matchesType = (this.entryType === 'All' || (this.entryType === 'New' && d.type === 'new') || (this.entryType === 'Renew' && d.type === 'renew'));
                                 const matchesSearch = (!this.searchQuery || d.search_blob.includes(this.searchQuery.toLowerCase()));
                                 return matchesClass && matchesStatus && matchesMonth && matchesType && matchesSearch;
                             });
                         },
                         get totalNewCollected() {
                             return this.filteredDonations.filter(d => d.type === 'new').reduce((sum, d) => sum + d.amount, 0);
                         },
                         get totalRenewCollected() {
                             return this.filteredDonations.filter(d => d.type === 'renew').reduce((sum, d) => sum + d.amount, 0);
                         },
                         get totalCollected() {
                             return this.filteredDonations.reduce((sum, d) => sum + d.amount, 0);
                         },
                         formatAmount(val) {
                             return parseFloat(val).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                         },
                         formatWhatsAppDigits(val) {
                             let d = val.replace(/\D+/g, '');
                             if (d.length === 10) d = '91' + d;
                             return d;
                         }
                     }">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-6 min-w-0">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">Donation Entries</h2>
                            <p class="text-sm text-gray-500 mt-1">Search, verify, message, or remove donation records.</p>
                        </div>
                    </div>

                    <!-- Statistics Cards -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-6">
                        <div class="bg-white border border-gray-100 p-4 sm:p-5 rounded-2xl shadow-sm relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-20 h-20 bg-gradient-to-br from-indigo-50 to-white rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Total New Collection</p>
                                <h3 class="text-2xl font-black text-indigo-800">&#8377;<span x-text="formatAmount(totalNewCollected)"></span></h3>
                            </div>
                        </div>
                        <div class="bg-white border border-gray-100 p-4 sm:p-5 rounded-2xl shadow-sm relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-20 h-20 bg-gradient-to-br from-emerald-50 to-white rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Total Renew Collection</p>
                                <h3 class="text-2xl font-black text-emerald-600">&#8377;<span x-text="formatAmount(totalRenewCollected)"></span></h3>
                            </div>
                        </div>
                        <div class="bg-white border border-gray-100 p-4 sm:p-5 rounded-2xl shadow-sm relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-20 h-20 bg-gradient-to-br from-blue-50 to-white rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Total Collection</p>
                                <h3 class="text-2xl font-black text-indigo-900">&#8377;<span x-text="formatAmount(totalCollected)"></span></h3>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-3 items-center justify-between bg-emerald-50/50">
                            <select x-model="selectedClass" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                <option>All Classes</option>
                                <?php foreach($classes as $c): ?>
                                <option><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select x-model="status" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                <option>All</option>
                                <option>Verified</option>
                                <option>Pending</option>
                            </select>
                            <select x-model="selectedMonth" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                <option value="All Months">All Months</option>
                                <option value="Jun">June</option>
                                <option value="Jul">July</option>
                                <option value="Aug">August</option>
                                <option value="Sep">September</option>
                                <option value="Oct">October</option>
                                <option value="Nov">November</option>
                                <option value="Dec">December</option>
                                <option value="Jan">January</option>
                                <option value="Feb">February</option>
                                <option value="Mar">March</option>
                            </select>
                            <select x-model="entryType" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                <option value="All">All Entries</option>
                                <option value="New">New Entry</option>
                                <option value="Renew">Renew</option>
                            </select>
                            <div class="relative w-full sm:w-80">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search donor, receiver, receipt, phone..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg outline-none">
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-white text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-6 font-bold">Receipt</th>
                                        <th class="py-4 px-6 font-bold">Donor</th>
                                        <th class="py-4 px-6 font-bold">Receiver</th>
                                        <th class="py-4 px-6 font-bold">Amount</th>
                                        <th class="py-4 px-6 font-bold">Status</th>
                                        <th class="py-4 px-6 font-bold text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    <template x-for="d in filteredDonations" :key="d.id">
                                        <tr class="hover:bg-gray-50">
                                            <td class="py-4 px-6 font-bold text-gray-900">
                                                <div class="flex flex-col">
                                                    <span x-text="d.receipt_no"></span>
                                                    <span class="text-xs text-gray-400 font-normal" x-text="d.date"></span>
                                                </div>
                                            </td>
                                            <td class="py-4 px-6">
                                                <div class="font-bold text-sm text-gray-800 flex items-center gap-2 mb-1">
                                                    <span x-text="d.donor_name"></span>
                                                    <span :class="d.type === 'new' ? 'bg-blue-100 text-blue-700 border-blue-200' : 'bg-emerald-100 text-emerald-700 border-emerald-200'" class="px-1.5 py-0.5 rounded text-[10px] font-bold border" x-text="d.type === 'new' ? 'New' : 'Renew'"></span>
                                                </div>
                                                <div class="text-xs text-gray-500 flex flex-col gap-0.5">
                                                    <template x-if="d.donor_phone">
                                                        <div class="flex items-center gap-1 text-gray-500">
                                                            <i class="fa-solid fa-phone text-[10px] text-gray-400"></i>
                                                            <a :href="'tel:' + d.donor_phone" class="hover:text-blue-600 transition-colors" x-text="d.donor_phone"></a>
                                                        </div>
                                                    </template>
                                                    <template x-if="d.donor_whatsapp">
                                                        <div class="flex items-center gap-1 text-green-600 font-semibold">
                                                            <i class="fa-brands fa-whatsapp text-[11px]"></i>
                                                            <a :href="'https://wa.me/' + formatWhatsAppDigits(d.donor_whatsapp)" target="_blank" class="hover:text-green-700 transition-colors" x-text="d.donor_whatsapp"></a>
                                                        </div>
                                                    </template>
                                                </div>
                                            </td>
                                            <td class="py-4 px-6">
                                                <span x-text="d.receiver_name"></span>
                                                <div class="text-xs text-gray-500" x-text="d.class_name"></div>
                                            </td>
                                            <td class="py-4 px-6 font-extrabold text-emerald-600">&#8377;<span x-text="formatAmount(d.amount)"></span></td>
                                            <td class="py-4 px-6">
                                                <span :class="d.is_verified === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-yellow-100 text-yellow-700'" class="px-2 py-1 rounded text-xs font-bold" x-text="d.is_verified === 1 ? 'Verified' : 'Pending'"></span>
                                            </td>
                                            <td class="py-4 px-6 text-right whitespace-nowrap">
                                                <button @click="adminDonationAction(d.id, d.is_verified === 1 ? 'unverify' : 'verify')" class="text-emerald-600 hover:text-emerald-800 mx-1" title="Verify"><i class="fa-solid fa-check-circle"></i></button>
                                                <a class="text-green-600 hover:text-green-800 mx-1" target="_blank" :href="'https://wa.me/' + formatWhatsAppDigits(d.donor_whatsapp || d.donor_phone) + '?text=' + encodeURIComponent('AL MAHABAH receipt ' + d.receipt_no + ' amount \u20B9' + d.amount)" title="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
                                                <button @click="if(confirm('Delete this donation?')) adminDonationAction(d.id, 'delete')" class="text-red-500 hover:text-red-700 mx-1" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr x-show="filteredDonations.length === 0">
                                        <td colspan="6" class="py-12 text-center text-gray-500">No donations found.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div x-show="currentTab === 'students'" x-transition style="display: none;"
                     x-data="{ 
                        searchQuery: '', 
                        selectedClass: 'All Classes',
                        cols: { name: true, class: true, reg: true, hn: true, pwd: true },
                        receiverBlob(row) {
                            return String(row || '').toLowerCase();
                        },
                        addReceiver() {
                            const name = prompt('Receiver name');
                            if (!name) return;
                            const className = prompt('Class (e.g. office)');
                            if (!className) return;
                            const regNumber = prompt('Register number', '000');
                            if (regNumber === null) return;
                            const hnNumber = prompt('HN number / Username', 'admin');
                            if (!hnNumber) return;
                            const password = prompt('Password', 'admin@123');
                            if (!password) return;
                            const formData = new FormData();
                            formData.append('action', 'add');
                            formData.append('name', name);
                            formData.append('class_name', className);
                            formData.append('reg_number', regNumber);
                            formData.append('hn_number', hnNumber);
                            formData.append('password', password);
                            fetch('api_admin_receiver_action.php', { method: 'POST', body: formData })
                                .then(res => res.json())
                                .then(data => {
                                    if (data.success) location.reload();
                                    else alert(data.message || 'Receiver add failed');
                                })
                                .catch(() => alert('Receiver add failed'));
                        },
                        editReceiver(receiver) {
                            const name = prompt('Receiver name', receiver.name);
                            if (name === null) return;
                            const className = prompt('Class', receiver.class_name);
                            if (className === null) return;
                            const regNumber = prompt('Register number', receiver.reg_number);
                            if (regNumber === null) return;
                            const hnNumber = prompt('HN number', receiver.hn_number);
                            if (hnNumber === null) return;
                            const password = prompt('Password', receiver.password);
                            if (password === null) return;
                            const formData = new FormData();
                            formData.append('action', 'update');
                            formData.append('id', receiver.id);
                            formData.append('name', name);
                            formData.append('class_name', className);
                            formData.append('reg_number', regNumber);
                            formData.append('hn_number', hnNumber);
                            formData.append('password', password);
                            fetch('api_admin_receiver_action.php', { method: 'POST', body: formData })
                                .then(res => res.json())
                                .then(data => {
                                    if (data.success) location.reload();
                                    else alert(data.message || 'Receiver update failed');
                                })
                                .catch(() => alert('Receiver update failed'));
                        },
                        deleteReceiver(id, name) {
                            if (!confirm('Delete receiver ' + name + '? This also deletes related donations.')) return;
                            const formData = new FormData();
                            formData.append('action', 'delete');
                            formData.append('id', id);
                            fetch('api_admin_receiver_action.php', { method: 'POST', body: formData })
                                .then(res => res.json())
                                .then(data => {
                                    if (data.success) location.reload();
                                    else alert(data.message || 'Receiver delete failed');
                                })
                                .catch(() => alert('Receiver delete failed'));
                        },
                        exportData(type) {
                            let table = document.getElementById('receiversTable');
                            let rows = Array.from(table.querySelectorAll('tbody tr')).filter(tr => tr.style.display !== 'none' && !tr.classList.contains('empty-row'));
                            
                            let data = [];
                            let headers = [];
                            if(this.cols.name) headers.push('Student Name');
                            if(this.cols.class && this.selectedClass === 'All Classes') headers.push('Class');
                            if(this.cols.hn) headers.push('HN (Attendance)');
                            if(this.cols.pwd) headers.push('Password');
                            data.push(headers);
                            
                            rows.forEach(tr => {
                                let rowData = [];
                                let cells = tr.querySelectorAll('td');
                                if(this.cols.name) rowData.push(cells[0].innerText.trim());
                                if(this.cols.class && this.selectedClass === 'All Classes') rowData.push(cells[1].innerText.trim());
                                if(this.cols.hn) rowData.push(cells[3].innerText.trim());
                                if(this.cols.pwd) rowData.push(cells[4].innerText.trim());
                                data.push(rowData);
                            });
                            
                            let fileNameBase = 'AL_MAHABAH_Campaigners_' + (this.selectedClass === 'All Classes' ? 'All_Classes' : this.selectedClass.replace(/[^a-zA-Z0-9]/g, '_'));
                            
                            if(type === 'excel') {
                                let ws = XLSX.utils.aoa_to_sheet(data);
                                let wb = XLSX.utils.book_new();
                                XLSX.utils.book_append_sheet(wb, ws, 'Campaigners');
                                XLSX.writeFile(wb, fileNameBase + '.xlsx');
                            } else if(type === 'pdf') {
                                const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                                const doc = new jsPDF({ orientation: 'landscape' });
                                doc.text('AL MAHABAH Campaigners List', 14, 15);
                                let columnStyles = {};
                                if (typeof headers !== 'undefined') {
                                    headers.forEach((h, idx) => {
                                        let term = h.toLowerCase().trim();
                                        if (['sl no', 'slno', 'status', 'hn', 'date', 'receipt', 'rank', 'class rank', 'campaigners', 'donors'].includes(term)) {
                                            columnStyles[idx] = { halign: 'center' };
                                        } else if (['amount', 'collected amount', 'value'].includes(term)) {
                                            columnStyles[idx] = { halign: 'right' };
                                        } else {
                                            columnStyles[idx] = { halign: 'left' };
                                        }
                                    });
                                }

                                doc.autoTable({
                                    head: [data[0]],
                                    body: data.slice(1),
                                    startY: 22,
                                    theme: 'grid',
                                    styles: {
                                        fontSize: 8.5,
                                        cellPadding: 4,
                                        valign: 'middle',
                                        overflow: 'linebreak',
                                        lineColor: [226, 232, 240],
                                        lineWidth: 0.5
                                    },
                                    headStyles: {
                                        fillColor: [30, 41, 59],
                                        textColor: [255, 255, 255],
                                        fontSize: 9.5,
                                        fontStyle: 'bold',
                                        halign: 'center'
                                    },
                                    columnStyles: columnStyles,
                                    alternateRowStyles: {
                                        fillColor: [248, 250, 252]
                                    }
                                });
                                doc.save(fileNameBase + '.pdf');
                            }
                        }
                     }">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-6 min-w-0">
                        <h2 class="text-2xl font-bold text-gray-900">Manage Campaigners Data</h2>
                        <div class="flex items-center gap-3">
                            <button @click="addReceiver()" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm px-4 py-2 rounded-lg font-bold shadow-sm transition-colors flex items-center gap-2" style="background-color: #4f46e5; color: white;">
                                <i class="fa-solid fa-plus"></i> Add Campaigner
                            </button>
                            <div x-data="{ showDownloadModal: false }" class="relative">
                                <button @click="showDownloadModal = true" class="btn-primary text-sm px-4 py-2 flex items-center gap-2">
                                    <i class="fa-solid fa-download"></i> Download Data
                                </button>
                            
                            <!-- Download Modal -->
                            <div x-show="showDownloadModal" @click.away="showDownloadModal = false" class="absolute right-0 mt-2 w-64 bg-white rounded-lg shadow-xl border border-gray-100 p-4 z-50" style="display: none;">
                                <h4 class="font-bold text-gray-900 mb-2">Select fields to download:</h4>
                                <div class="space-y-2 mb-4">
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.name" class="rounded text-royalblue"> Name</label>
                                    <label class="flex items-center gap-2" x-show="selectedClass === 'All Classes'"><input type="checkbox" x-model="cols.class" class="rounded text-royalblue"> Class</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.hn" class="rounded text-royalblue"> HN (Attendance No)</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.pwd" class="rounded text-royalblue"> Password</label>
                                </div>
                                <div class="flex gap-2">
                                    <button @click="exportData('excel')" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-excel"></i> Excel</button>
                                    <button @click="exportData('pdf')" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-pdf"></i> PDF</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-4 items-center justify-between bg-gray-50/50">
                            <div class="flex gap-2">
                                <select x-model="selectedClass" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border focus:border-skyblue">
                                    <option>All Classes</option>
                                    <?php foreach($classes as $c): ?>
                                    <option><?php echo htmlspecialchars($c); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="relative w-64">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search by name, class, phone, hn..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg focus:border-skyblue outline-none">
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse" id="receiversTable">
                                <thead>
                                    <tr class="bg-white text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-6 font-bold">Student Name</th>
                                        <th class="py-4 px-6 font-bold">Class</th>
                                        <th class="py-4 px-6 font-bold">Phone Number</th>
                                        <th class="py-4 px-6 font-bold">HN (Attendance)</th>
                                        <th class="py-4 px-6 font-bold">Password</th>
                                        <th class="py-4 px-6 font-bold text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="text-sm divide-y divide-gray-50">
                                    <?php
                                    $receivers_query = "SELECT * FROM receivers ORDER BY class_name, LENGTH(hn_number) ASC, hn_number ASC, name ASC"; 
                                    $receivers_result = $conn->query($receivers_query);
                                    if($receivers_result && $receivers_result->num_rows > 0):
                                        while($row = $receivers_result->fetch_assoc()):
                                    ?>
                                    <tr class="hover:bg-gray-50 transition-colors"
                                        x-show="(selectedClass === 'All Classes' || '<?php echo addslashes($row['class_name']); ?>' === selectedClass) && 
                                                receiverBlob('<?php echo addslashes($row['name'].' '.$row['class_name'].' '.($row['phone'] ?? $row['reg_number']).' '.$row['hn_number']); ?>').includes(searchQuery.toLowerCase())">
                                        <td class="py-4 px-6 font-medium text-gray-900"><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td class="py-4 px-6">
                                            <span class="bg-blue-100 text-royalblue text-xs font-bold px-2 py-1 rounded"><?php echo htmlspecialchars($row['class_name']); ?></span>
                                        </td>
                                        <td class="py-4 px-6 text-gray-600"><?php echo htmlspecialchars($row['phone'] ?? $row['reg_number']); ?></td>
                                        <td class="py-4 px-6 text-gray-600 font-bold"><?php echo htmlspecialchars($row['hn_number']); ?></td>
                                        <td class="py-4 px-6 text-gray-600"><code><?php echo htmlspecialchars($row['password']); ?></code></td>
                                        <td class="py-4 px-6 text-right">
                                            <button type="button" onclick="window.open('dashboard-receiver.php?view_id=<?php echo (int)$row['id']; ?>', '_blank')" class="text-emerald-500 hover:text-emerald-700 mx-1" title="View Dashboard"><i class="fa-solid fa-eye"></i></button>
                                            <button type="button" @click='editReceiver(<?php echo htmlspecialchars(json_encode([
                                                'id' => (int)$row['id'],
                                                'name' => $row['name'],
                                                'class_name' => $row['class_name'],
                                                'reg_number' => $row['reg_number'],
                                                'hn_number' => $row['hn_number'],
                                                'password' => $row['password']
                                            ]), ENT_QUOTES, 'UTF-8'); ?>)' class="text-blue-500 hover:text-blue-700 mx-1" title="Edit receiver"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <button type="button" @click='deleteReceiver(<?php echo (int)$row['id']; ?>, <?php echo htmlspecialchars(json_encode($row['name']), ENT_QUOTES, 'UTF-8'); ?>)' class="text-red-500 hover:text-red-700 mx-1" title="Delete receiver"><i class="fa-solid fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php 
                                        endwhile;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="6" class="py-12 text-center text-gray-500">
                                            <i class="fa-solid fa-folder-open text-4xl mb-3 text-gray-300"></i>
                                            <p>No receiver data uploaded yet. Use Excel import in developer tools.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- STUDENT STATS TAB -->
                <div x-show="currentTab === 'student_stats'" x-transition style="display: none;"
                     x-data="{ 
                        searchQuery: '', 
                        selectedClass: 'All Classes',
                        cols: { hn: true, name: true, coll: true, donors: true, rank: true },
                        exportData(type) {
                            let table = document.getElementById('statsTable');
                            let rows = Array.from(table.querySelectorAll('tbody tr')).filter(tr => tr.style.display !== 'none' && tr.children.length > 1);
                            
                            let data = [];
                            let headers = [];
                            if(this.cols.hn) headers.push('HN');
                            if(this.cols.name) headers.push('Name');
                            if(this.cols.coll) headers.push('Collected Amount');
                            if(this.cols.donors) headers.push('Donors');
                            if(this.cols.rank) headers.push('Rank', 'Class Rank');
                            data.push(headers);
                            
                            rows.forEach(tr => {
                                let rowData = [];
                                let cells = tr.querySelectorAll('td');
                                if(this.cols.hn) rowData.push(cells[1].innerText.trim());
                                if(this.cols.name) rowData.push(cells[0].innerText.split('\n')[0].trim());
                                if(this.cols.coll) rowData.push(cells[3].innerText.replace(/[^\d.-]/g, '').trim());
                                if(this.cols.donors) rowData.push(cells[4].innerText.trim());
                                if(this.cols.rank) rowData.push(cells[5].innerText.trim(), cells[6].innerText.trim());
                                data.push(rowData);
                            });
                            
                            let fileNameBase = 'AL_MAHABAH_Campaigners_Stats_' + (this.selectedClass === 'All Classes' ? 'All_Classes' : this.selectedClass.replace(/[^a-zA-Z0-9]/g, '_'));
                            
                            if(type === 'excel') {
                                let ws = XLSX.utils.aoa_to_sheet(data);
                                let wb = XLSX.utils.book_new();
                                XLSX.utils.book_append_sheet(wb, ws, 'Stats');
                                XLSX.writeFile(wb, fileNameBase + '.xlsx');
                            } else if(type === 'pdf') {
                                const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                                const doc = new jsPDF({ orientation: 'landscape' });
                                doc.text('AL MAHABAH Campaigners Statistics', 14, 15);
                                let columnStyles = {};
                                if (typeof headers !== 'undefined') {
                                    headers.forEach((h, idx) => {
                                        let term = h.toLowerCase().trim();
                                        if (['sl no', 'slno', 'status', 'hn', 'date', 'receipt', 'rank', 'class rank', 'campaigners', 'donors'].includes(term)) {
                                            columnStyles[idx] = { halign: 'center' };
                                        } else if (['amount', 'collected amount', 'value'].includes(term)) {
                                            columnStyles[idx] = { halign: 'right' };
                                        } else {
                                            columnStyles[idx] = { halign: 'left' };
                                        }
                                    });
                                }

                                doc.autoTable({
                                    head: [data[0]],
                                    body: data.slice(1),
                                    startY: 22,
                                    theme: 'grid',
                                    styles: {
                                        fontSize: 8.5,
                                        cellPadding: 4,
                                        valign: 'middle',
                                        overflow: 'linebreak',
                                        lineColor: [226, 232, 240],
                                        lineWidth: 0.5
                                    },
                                    headStyles: {
                                        fillColor: [30, 41, 59],
                                        textColor: [255, 255, 255],
                                        fontSize: 9.5,
                                        fontStyle: 'bold',
                                        halign: 'center'
                                    },
                                    columnStyles: columnStyles,
                                    alternateRowStyles: {
                                        fillColor: [248, 250, 252]
                                    }
                                });
                                doc.save(fileNameBase + '.pdf');
                            }
                        }
                     }">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Campaigners Statistics & Progress</h2>
                        <div x-data="{ showDownloadModal2: false }" class="relative">
                            <button @click="showDownloadModal2 = true" class="btn-primary text-sm px-4 py-2 flex items-center gap-2">
                                <i class="fa-solid fa-download"></i> Download Report
                            </button>
                            <div x-show="showDownloadModal2" @click.away="showDownloadModal2 = false" class="absolute right-0 mt-2 w-64 bg-white rounded-lg shadow-xl border border-gray-100 p-4 z-50" style="display: none;">
                                <h4 class="font-bold text-gray-900 mb-2">Select fields to download:</h4>
                                <div class="space-y-2 mb-4 text-sm">
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.hn" class="rounded text-royalblue"> HN</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.name" class="rounded text-royalblue"> Name</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.coll" class="rounded text-royalblue"> Collected Amount</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.donors" class="rounded text-royalblue"> Donors</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" x-model="cols.rank" class="rounded text-royalblue"> Ranks</label>
                                </div>
                                <div class="flex gap-2">
                                    <button @click="exportData('excel')" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-excel"></i> Excel</button>
                                    <button @click="exportData('pdf')" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-pdf"></i> PDF</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-4 items-center justify-between bg-gray-50/50">
                            <div class="flex gap-2">
                                <select x-model="selectedClass" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border focus:border-skyblue">
                                    <option>All Classes</option>
                                    <?php foreach($classes as $c): ?>
                                    <option><?php echo htmlspecialchars($c); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="relative w-64">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search campaigner..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg focus:border-skyblue outline-none">
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse" id="statsTable">
                                <thead>
                                    <tr class="bg-white text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-6 font-bold">Name & Class</th>
                                        <th class="py-4 px-6 font-bold">HN</th>
                                        <th class="py-4 px-6 font-bold">Phone</th>
                                        <th class="py-4 px-6 font-bold">Collected Amount</th>
                                        <th class="py-4 px-6 font-bold">Donors</th>
                                        <th class="py-4 px-6 font-bold">Rank</th>
                                        <th class="py-4 px-6 font-bold">Class Rank</th>
                                    </tr>
                                </thead>
                                <tbody class="text-sm divide-y divide-gray-50">
                                    <?php
                                    $stats_result = false;
                                    $stats_error = "";
                                    try {
                                        $stats_query = "
                                            SELECT 
                                                r.id,
                                                r.reg_number,
                                                r.password, 
                                                r.phone,
                                                r.name, 
                                                r.class_name, 
                                                r.hn_number, 
                                                COALESCE(SUM(d.amount), 0) as collected,
                                                COUNT(d.id) as donors
                                            FROM receivers r 
                                            LEFT JOIN donations d ON r.id = d.receiver_id 
                                            GROUP BY r.id 
                                            ORDER BY LENGTH(r.hn_number) ASC, r.hn_number ASC, r.name ASC
                                        ";
                                        $stats_result = $conn->query($stats_query);
                                    } catch(Exception $e) {
                                        $stats_error = $e->getMessage();
                                    }
                                    $rank = 1;
                                    if($stats_result && $stats_result->num_rows > 0):
                                        while($row = $stats_result->fetch_assoc()):
                                    ?>
                                    <tr class="hover:bg-gray-50 transition-colors"
                                        x-show="(selectedClass === 'All Classes' || '<?php echo addslashes($row['class_name']); ?>' === selectedClass) && 
                                                ('<?php echo strtolower(addslashes($row['name'].' '.$row['reg_number'].' '.$row['phone'].' '.$row['hn_number'])); ?>'.includes(searchQuery.toLowerCase()))">
                                        <td class="py-4 px-6">
                                            <div class="font-bold text-gray-900"><?php echo htmlspecialchars($row['name']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($row['class_name']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-gray-600 font-bold"><?php echo htmlspecialchars($row['hn_number']); ?></td>
                                        <td class="py-4 px-6 text-gray-600 font-medium whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <span><?php echo htmlspecialchars($row['phone'] ?? 'N/A'); ?></span>
                                                <?php if(!empty($row['phone'])): ?>
                                                <button @click="navigator.clipboard.writeText('<?php echo addslashes($row['phone']); ?>'); $el.innerHTML='<i class=\'fa-solid fa-check text-green-500\'></i>'; setTimeout(() => $el.innerHTML='<i class=\'fa-regular fa-copy\'></i>', 2000)" class="text-gray-400 hover:text-indigo-600 transition-colors" title="Copy Phone Number">
                                                    <i class="fa-regular fa-copy"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="py-4 px-6 font-bold text-green-600">&#8377;<?php echo number_format($row['collected'], 2); ?></td>
                                        <td class="py-4 px-6 text-gray-600"><?php echo $row['donors']; ?></td>
                                        <td class="py-4 px-6">
                                            <span class="bg-gray-100 text-gray-700 text-xs font-bold px-2 py-1 rounded">#<?php echo $rank++; ?></span>
                                        </td>
                                        <td class="py-4 px-6">
                                            <span class="bg-emerald-100 text-emerald-700 text-xs font-bold px-2 py-1 rounded">#<?php echo $class_rank_map[$row['id']] ?? '-'; ?></span>
                                        </td>
                                    </tr>
                                    <?php 
                                        endwhile;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="7" class="py-12 text-center text-gray-500">
                                            <?php if($stats_error): ?>
                                                <i class="fa-solid fa-triangle-exclamation text-4xl mb-3 text-red-400"></i>
                                                <p class="text-red-500">Database Error: <?php echo htmlspecialchars($stats_error); ?></p>
                                                <p class="text-xs text-gray-400 mt-2">Please ensure the database schema is up to date.</p>
                                            <?php else: ?>
                                                <i class="fa-solid fa-folder-open text-4xl mb-3 text-gray-300"></i>
                                                <p>No statistical data to show. Upload campaigners first.</p>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- VERIFY PHYSICAL TAB -->
                <div x-show="currentTab === 'verify'" x-transition style="display: none;"
                     x-data="verifyTabAdmin()">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Verify Physical Collections</h2>
                        <p class="text-sm text-gray-500 mt-1">Approve amounts received directly from campaigners' hands.</p>
                    </div>

                    <?php
                    $admin_verify_stats = ['All Classes' => ['collected' => 0, 'verified' => 0, 'handed' => 0, 'donors' => 0]];
                    $admin_stats_q = $conn->query("
                        SELECT 
                            r.class_name,
                            SUM(d.amount) as total_collected,
                            SUM(CASE 
                                WHEN d.is_verified = 1 AND (d.verified_months = '' OR d.verified_months IS NULL) THEN d.amount
                                WHEN d.verified_months != '' AND d.verified_months IS NOT NULL THEN 
                                    (d.amount / 
                                     CASE 
                                       WHEN d.donation_month LIKE '%10 Months%' OR d.donation_month LIKE '%All Months%' THEN 10 
                                       WHEN d.donation_month = '' OR d.donation_month IS NULL THEN 1
                                       ELSE (LENGTH(d.donation_month) - LENGTH(REPLACE(d.donation_month, ',', '')) + 1) 
                                     END
                                    ) 
                                    * 
                                    (LENGTH(d.verified_months) - LENGTH(REPLACE(d.verified_months, ',', '')) + 1)
                                ELSE 0 
                            END) as total_verified,
                            COUNT(d.id) as total_donors
                        FROM receivers r
                        LEFT JOIN donations d ON r.id = d.receiver_id
                        GROUP BY r.class_name
                    ");
                    if($admin_stats_q) {
                        while($row = $admin_stats_q->fetch_assoc()) {
                            $cn = $row['class_name'];
                            if(!$cn) continue;
                            $col = (float)$row['total_collected'];
                            $ver = (float)$row['total_verified'];
                            $don = (int)$row['total_donors'];
                            $admin_verify_stats[$cn] = ['collected' => $col, 'verified' => $ver, 'handed' => 0, 'donors' => $don];
                            $admin_verify_stats['All Classes']['collected'] += $col;
                            $admin_verify_stats['All Classes']['verified'] += $ver;
                            $admin_verify_stats['All Classes']['donors'] += $don;
                        }
                    }

                    $admin_ho_q = $conn->query("SELECT class_name, amount_handed_over FROM class_leaders");
                    if($admin_ho_q) {
                        while($row = $admin_ho_q->fetch_assoc()) {
                            $cn = $row['class_name'];
                            $ho = (float)$row['amount_handed_over'];
                            if(isset($admin_verify_stats[$cn])) {
                                $admin_verify_stats[$cn]['handed'] = $ho;
                            }
                            $admin_verify_stats['All Classes']['handed'] += $ho;
                        }
                    }
                    ?>

                    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-6 sm:mb-8">
                        <div class="bg-white border border-gray-100 p-4 sm:p-6 rounded-2xl shadow-sm hover:shadow-md transition-shadow relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-24 h-24 bg-gradient-to-br from-indigo-50 to-white rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <div class="flex items-center gap-3 mb-2">
                                    <div class="w-8 h-8 rounded-full bg-indigo-50 flex items-center justify-center text-indigo-600">
                                        <i class="fa-solid fa-users text-sm"></i>
                                    </div>
                                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider">Total Donors</h3>
                                </div>
                                <div class="mt-4">
                                    <span class="text-3xl font-black text-indigo-900"><span x-text="Number(current.donors || 0).toLocaleString('en-IN')"></span></span>
                                </div>
                                <div class="mt-2 text-xs font-medium text-gray-400 flex items-center gap-1">
                                    <i class="fa-solid fa-users"></i> All donors including pending
                                </div>
                            </div>
                        </div>
                        <div class="bg-white border border-gray-100 p-4 sm:p-6 rounded-2xl shadow-sm hover:shadow-md transition-shadow relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-24 h-24 bg-gradient-to-br from-indigo-50 to-white rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <div class="flex items-center gap-3 mb-2">
                                    <div class="w-8 h-8 rounded-full bg-indigo-50 flex items-center justify-center text-indigo-600">
                                        <i class="fa-solid fa-indian-rupee-sign text-sm"></i>
                                    </div>
                                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider">Total Collected</h3>
                                </div>
                                <div class="mt-4">
                                    <span class="text-3xl font-black text-indigo-900">&#8377;<span x-text="Number(current.collected || 0).toLocaleString('en-IN')"></span></span>
                                </div>
                                <div class="mt-2 text-xs font-medium text-gray-400 flex items-center gap-1">
                                    <i class="fa-solid fa-circle-info"></i> Overall <span x-text="selectedClass === 'All Classes' ? 'total' : 'class'"></span> collection
                                </div>
                            </div>
                        </div>

                        <div class="bg-gradient-to-br from-blue-50 to-white border border-blue-100 p-4 sm:p-6 rounded-2xl shadow-sm hover:shadow-md transition-shadow relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-24 h-24 bg-gradient-to-br from-blue-100 to-blue-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <div class="flex items-center gap-3 mb-2">
                                    <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-blue-600">
                                        <i class="fa-solid fa-check-double text-sm"></i>
                                    </div>
                                    <h3 class="text-sm font-bold text-blue-700 uppercase tracking-wider">Total Verified</h3>
                                </div>
                                <div class="mt-4">
                                    <span class="text-3xl font-black text-blue-900">&#8377;<span x-text="Number(current.verified || 0).toLocaleString('en-IN')"></span></span>
                                </div>
                                <div class="mt-2 text-xs font-medium text-blue-600/70 flex items-center gap-1">
                                    <i class="fa-solid fa-circle-check"></i> Amount verified by leader
                                </div>
                            </div>
                        </div>

                        <div class="bg-gradient-to-br from-emerald-50 to-white border border-emerald-100 p-4 sm:p-6 rounded-2xl shadow-sm hover:shadow-md transition-shadow relative overflow-hidden group">
                            <div class="absolute right-0 top-0 w-24 h-24 bg-gradient-to-br from-emerald-100 to-emerald-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110"></div>
                            <div class="relative z-10">
                                <div class="flex items-center gap-3 mb-2">
                                    <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">
                                        <i class="fa-solid fa-hand-holding-dollar text-sm"></i>
                                    </div>
                                    <h3 class="text-sm font-bold text-emerald-700 uppercase tracking-wider">Handed Over</h3>
                                </div>
                                <div class="mt-4">
                                    <span class="text-3xl font-black text-emerald-900">&#8377;<span x-text="Number(current.handed || 0).toLocaleString('en-IN')"></span></span>
                                </div>
                                <div class="mt-2 text-xs font-medium text-emerald-600/70 flex items-center gap-1">
                                    <i class="fa-solid fa-shield-halved"></i> Amount handed to admin
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-6 flex flex-col sm:flex-row gap-4">
                        <select x-model="selectedClass" class="w-full sm:w-64 py-2 px-3 text-sm border border-gray-200 rounded-lg outline-none focus:border-indigo-500 bg-white shadow-sm">
                            <option value="All Classes">All Classes</option>
                            <?php foreach($classes as $c): ?>
                            <option><?php echo htmlspecialchars($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="relative w-full sm:w-80">
                            <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                            <input type="text" x-model="searchQuery" placeholder="Search campaigner by name or HN..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all bg-white shadow-sm">
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php
                        $campaigners_q = $conn->query("
                            SELECT r.id, r.name, r.hn_number, r.class_name, r.phone,
                                   COALESCE(SUM(d.amount), 0) AS total_collected,
                            SUM(CASE 
                                WHEN d.is_verified = 1 AND (d.verified_months = '' OR d.verified_months IS NULL) THEN d.amount
                                WHEN d.verified_months != '' AND d.verified_months IS NOT NULL THEN 
                                    (d.amount / 
                                     CASE 
                                       WHEN d.donation_month LIKE '%10 Months%' OR d.donation_month LIKE '%All Months%' THEN 10 
                                       WHEN d.donation_month = '' OR d.donation_month IS NULL THEN 1
                                       ELSE (LENGTH(d.donation_month) - LENGTH(REPLACE(d.donation_month, ',', '')) + 1) 
                                     END
                                    ) 
                                    * 
                                    (LENGTH(d.verified_months) - LENGTH(REPLACE(d.verified_months, ',', '')) + 1)
                                ELSE 0 
                            END) AS total_verified_amount,
                                   COUNT(d.id) AS total_donors,
                                   SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) AS verified_donors
                            FROM receivers r
                            LEFT JOIN donations d ON r.id = d.receiver_id
                            GROUP BY r.id, r.class_name, r.hn_number
                            ORDER BY r.class_name, LENGTH(r.hn_number), r.hn_number
                        ");
                        if ($campaigners_q && $campaigners_q->num_rows > 0):
                            while($c = $campaigners_q->fetch_assoc()):
                                $percent = $c['total_donors'] > 0 ? ($c['verified_donors'] / $c['total_donors']) * 100 : 0;
                                $colorClass = $percent == 100 ? 'bg-green-500' : ($percent >= 50 ? 'bg-yellow-400' : 'bg-red-500');
                        ?>
                        <div x-show="(selectedClass === 'All Classes' || selectedClass === '<?php echo addslashes($c['class_name']); ?>') && (searchQuery === '' || '<?php echo strtolower(addslashes($c['name'].' '.$c['hn_number'])); ?>'.includes(searchQuery.toLowerCase()))" data-searchname="<?php echo strtolower(htmlspecialchars($c['name'].' '.$c['hn_number'])); ?>" x-data="{ expanded: false }" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                            <div @click="expanded = !expanded" class="p-4 flex flex-col sm:flex-row sm:items-center justify-between cursor-pointer hover:bg-gray-50 transition gap-4">
                                <div class="flex-1">
                                    <h3 class="font-bold text-gray-900 text-lg flex items-center flex-wrap gap-2">
                                        <?php echo htmlspecialchars($c['name']); ?> 
                                        <span class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded font-bold">HN: <?php echo htmlspecialchars($c['hn_number']); ?></span>
                                        <span class="text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded font-bold"><?php echo htmlspecialchars($c['class_name']); ?></span>
                                    </h3>
                                    <div class="text-sm text-gray-500 mt-1 flex gap-3 flex-wrap">
                                        <?php if(!empty($c['phone'])): ?>
                                        <span><i class="fa-solid fa-phone text-gray-400 text-[10px] mr-1"></i><a href="tel:<?php echo htmlspecialchars($c['phone']); ?>" class="hover:text-blue-600 transition-colors"><?php echo htmlspecialchars($c['phone']); ?></a></span>
                                        <span class="text-gray-300">|</span>
                                        <?php endif; ?>
                                        <span>Total Collected: <span class="font-bold text-green-600">&#8377;<?php echo number_format($c['total_collected'], 2); ?></span></span>
                                        <span>Verified: <span class="font-bold text-blue-600">&#8377;<?php echo number_format($c['total_verified_amount'], 2); ?></span></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-4 w-full sm:w-auto justify-between sm:justify-end">
                                    <div class="text-right">
                                        <div class="text-[11px] font-bold text-gray-700 mb-1.5"><?php echo $c['verified_donors']; ?> / <?php echo $c['total_donors']; ?> Verified</div>
                                        <div class="w-24 sm:w-32 bg-gray-200 rounded-full h-2 shadow-inner">
                                            <div class="<?php echo $colorClass; ?> h-2 rounded-full transition-all duration-500" style="width: <?php echo $percent; ?>%"></div>
                                        </div>
                                    </div>
                                    <i class="fa-solid fa-chevron-down text-gray-400 transition-transform" :class="expanded ? 'rotate-180' : ''"></i>
                                </div>
                            </div>
                            
                            <!-- Expanded Receipts List -->
                            <div x-show="expanded" x-collapse class="border-t border-gray-100 bg-gray-50/50 p-4" style="display: none;">
                                <?php
                                $receipts_q = $conn->query("SELECT * FROM donations WHERE receiver_id = " . (int)$c['id'] . " ORDER BY id DESC");
                                if ($receipts_q && $receipts_q->num_rows > 0):
                                    echo '<div class="space-y-3">';
                                    while($r = $receipts_q->fetch_assoc()):
                                        $r_months = array_filter(array_map('trim', explode(',', $r['donation_month'] ?? '')));
                                        $num_months = count($r_months);
                                        if (stripos($r['donation_month'] ?? '', '10 Months') !== false || 
                                            stripos($r['donation_month'] ?? '', 'All Months') !== false || 
                                            stripos($r['month_plan'] ?? '', 'All Months') !== false) {
                                            $num_months = 10;
                                            $r_months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                                        }
                                        if ($num_months === 0) {
                                            $num_months = 1;
                                            $r_months = [$r['donation_month'] ?: 'One Time Payment'];
                                        }
                                        $amount_per_month = $r['amount'] / $num_months;
                                        
                                        foreach($r_months as $m_name):
                                            $verified_months_arr = array_filter(array_map('trim', explode(',', $r['verified_months'] ?? '')));
                                            $is_verif_old = ($r['is_verified'] ?? 0) == 1;
                                            if ($is_verif_old && empty($verified_months_arr)) {
                                                $is_verified_m = true;
                                            } else {
                                                $is_verified_m = in_array($m_name, $verified_months_arr);
                                            }
                                ?>
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between bg-white p-3 rounded-lg border border-gray-200 shadow-sm gap-3">
                                    <div class="flex-1 min-w-0">
                                        <div class="font-bold text-gray-800 text-sm truncate"><?php echo htmlspecialchars($r['donor_name']); ?></div>
                                        <div class="text-xs text-gray-500 mt-1 flex flex-wrap gap-2">
                                            <span class="font-bold text-green-600">&#8377;<?php echo number_format($amount_per_month); ?></span>
                                            <span class="bg-indigo-100 text-indigo-700 px-2 rounded font-bold"><?php echo htmlspecialchars($m_name); ?></span>
                                            <span>&bull;</span>
                                            <span><?php echo date('d M Y', strtotime($r['donation_date'])); ?></span>
                                        </div>
                                    </div>
                                    <div class="flex gap-2">
                                        
                                        <?php if(!$is_verified_m): ?>
                                        <button @click.stop="if(confirm('Verify <?php echo $m_name; ?>?')){ let fd=new FormData(); fd.append('action','verify'); fd.append('donation_id', <?php echo $r['id']; ?>); fd.append('month', '<?php echo $m_name; ?>'); fetch('api_verify_receipt.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.location.reload(); else alert(res.message);}); }" class="text-xs bg-emerald-500 text-white hover:bg-emerald-600 px-4 py-1.5 rounded font-bold transition flex items-center justify-center shadow-sm">Verify</button>
                                        <?php else: ?>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                            <button @click.stop="if(confirm('Unverify <?php echo $m_name; ?>?')){ let fd=new FormData(); fd.append('action','verify'); fd.append('donation_id', <?php echo $r['id']; ?>); fd.append('month', '<?php echo $m_name; ?>'); fd.append('unverify', 1); fetch('api_verify_receipt.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.location.reload(); else alert(res.message);}); }" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <button @click="deleteDonation(<?php echo $r['id']; ?>, $event)" class="text-xs bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 px-3 py-1.5 rounded font-bold transition flex items-center justify-center gap-1 ml-1" title="Delete Donation"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                    </div>
                                </div>
                                <?php 
                                        endforeach;
                                    endwhile;
                                    echo '</div>';
                                else:
                                ?>
                                <div class="text-sm text-gray-500 text-center py-6 bg-white rounded-lg border border-gray-100 shadow-sm"><i class="fa-solid fa-receipt text-2xl text-gray-300 mb-2 block"></i>No receipts found.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; else: ?>
                        <div class="text-center py-8 bg-white rounded-xl border border-gray-100">
                            <i class="fa-solid fa-users-slash text-4xl text-gray-300 mb-3"></i>
                            <p class="text-gray-500 font-medium">No campaigners found.</p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Receipt Modal -->
                    <div x-show="viewModalOpen" class="fixed inset-0 z-[100] bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition>
                        <div @click.away="viewModalOpen = false" class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-sm mx-auto overflow-hidden shadow-2xl relative">
                            <div class="bg-indigo-600 p-4 text-center text-white">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-receipt mr-2"></i>Receipt Details</h3>
                                <button @click="viewModalOpen = false" class="absolute top-4 right-4 text-white/80 hover:text-white transition"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Receipt No</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.receipt_no"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Donor Name</span>
                                    <span class="font-bold text-gray-800 text-sm text-right" x-text="receiptData.donor_name"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Amount</span>
                                    <span class="font-black text-green-600 text-lg">&#8377;<span x-text="receiptData.amount"></span></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Date</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.date"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Plan</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.plan || 'N/A'"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Month</span>
                                    <span class="font-bold text-indigo-600 text-sm bg-indigo-50 px-2 py-0.5 rounded text-right" x-text="receiptData.month"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- CLASS COLLECTIONS TAB -->
                <?php
                $all_handovers = [];
                $ho_exist = $conn->query("SHOW TABLES LIKE 'class_handovers'");
                if($ho_exist && $ho_exist->num_rows > 0) {
                    $ho_q = $conn->query("SELECT id, class_name, receipt_no, handover_month, amount FROM class_handovers ORDER BY created_at DESC LIMIT 200");
                    if ($ho_q) {
                        while($row = $ho_q->fetch_assoc()) { $all_handovers[] = $row; }
                    }
                }
                ?>
                <div x-show="currentTab === 'class_collections'" x-transition style="display: none;"
                     x-data="{ 
                        className: '', 
                        handoverMonth: '<?php echo date('F Y'); ?>', 
                        amount: '', 
                        leaderName: '', 
                        leaderPhone: '', 
                        adminName: '<?php echo htmlspecialchars($_SESSION['admin_username'] ?? 'Admin'); ?>',
                        searchQuery: '',
                        selectedClass: 'All Classes',
                        existingReceiptId: '',
                        allHandovers: <?php $json = json_encode($all_handovers); echo htmlspecialchars($json ? $json : '[]', ENT_QUOTES, 'UTF-8'); ?>,
                        get availableHandovers() {
                            return this.allHandovers.filter(h => h.class_name === this.className);
                        },
                        saveHandover() {
                            if(!this.className || !this.amount || !this.leaderName || !this.adminName) {
                                alert('Please fill all required fields'); return;
                            }
                            const formData = new FormData();
                            formData.append('class_name', this.className);
                            formData.append('handover_month', this.handoverMonth);
                            formData.append('amount', this.amount);
                            formData.append('leader_name', this.leaderName);
                            formData.append('leader_phone', this.leaderPhone);
                            formData.append('admin_name', this.adminName);
                            formData.append('existing_receipt_id', this.existingReceiptId);
                            
                            fetch('api_save_class_handover.php', { method: 'POST', body: formData })
                            .then(res => res.json())
                            .then(data => {
                                if(data.success) {
                                    alert('Collection verified successfully!');
                                    window.open('print_handover_receipt.php?id=' + data.data.id, '_blank');
                                    location.reload();
                                } else {
                                    alert(data.message || 'Error saving collection');
                                }
                            })
                            .catch(() => alert('Network error'));
                        },
                        unverify(id) {
                            if(confirm('Are you sure you want to unverify this donation?')) {
                                const formData = new FormData();
                                formData.append('donation_id', id);
                                fetch('api_unverify_receipt.php', { method: 'POST', body: formData })
                                .then(res => res.json())
                                .then(data => {
                                    if(data.success) location.reload();
                                    else alert(data.message || 'Failed to unverify');
                                });
                            }
                        }
                     }">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-6 min-w-0">
                        <h2 class="text-2xl font-bold text-gray-900">Class Collections</h2>
                        <p class="text-sm text-gray-500">Manage handovers and approve amounts received from Class Leaders.</p>
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6 min-w-0">
                        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Class Name</label>
                                <select x-model="className" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none">
                                    <option value="">Select Class</option>
                                    <?php foreach($classes as $c): ?>
                                    <option><?php echo htmlspecialchars($c); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Handover Month</label>
                                <input type="text" x-model="handoverMonth" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none" placeholder="e.g. May 2026">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Amount Received (&#8377;)</label>
                                <input type="number" x-model="amount" class="w-full py-3 px-4 text-lg font-bold text-green-600 border border-gray-200 rounded-lg focus:border-royalblue outline-none" placeholder="Enter amount">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Leader Name</label>
                                <input type="text" x-model="leaderName" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none" placeholder="Name of leader">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Leader Phone</label>
                                <input type="text" x-model="leaderPhone" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none" placeholder="WhatsApp number">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-700 mb-2">Admin Name</label>
                                <input type="text" x-model="adminName" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none">
                            </div>
                            <div x-show="className !== ''" class="md:col-span-2 lg:col-span-3 border-t border-gray-100 pt-4 mt-2">
                                <label class="block text-sm font-bold text-gray-700 mb-2">Append to Existing Receipt (Optional)</label>
                                <select x-model="existingReceiptId" class="w-full py-3 px-4 text-sm border border-gray-200 rounded-lg focus:border-royalblue outline-none">
                                    <option value="">-- Create New Receipt --</option>
                                    <template x-for="ho in availableHandovers" :key="ho.id">
                                        <option :value="ho.id" x-text="'Receipt: ' + ho.receipt_no + ' | Month: ' + ho.handover_month + ' | Amount: ₹' + ho.amount"></option>
                                    </template>
                                </select>
                                <p class="text-xs text-gray-500 mt-1"><i class="fa-solid fa-circle-info mr-1"></i>If selected, the amount will be added to this receipt instead of generating a new one.</p>
                            </div>
                            <div class="md:col-span-2 lg:col-span-3 flex justify-end">
                                <button @click="saveHandover()" class="w-full sm:w-auto bg-green-500 hover:bg-green-600 text-white font-bold py-3 px-8 rounded-lg transition shadow-md">
                                    <i class="fa-solid fa-check-circle mr-2"></i> Save & Generate Receipt
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <h3 class="text-lg font-bold text-gray-900 mt-8 mb-4">Recent Class Handovers</h3>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-gray-50 text-gray-500 text-sm">
                                    <th class="py-3 px-4 font-semibold">Receipt No</th>
                                    <th class="py-3 px-4 font-semibold">Class Details</th>
                                    <th class="py-3 px-4 font-semibold">Leader</th>
                                    <th class="py-3 px-4 font-semibold">Amount & Month</th>
                                    <th class="py-3 px-4 font-semibold">Date</th>
                                    <th class="py-3 px-4 font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php
                                $handovers_exist = $conn->query("SHOW TABLES LIKE 'class_handovers'");
                                if($handovers_exist && $handovers_exist->num_rows > 0) {
                                    $recent_handovers = $conn->query("SELECT * FROM class_handovers ORDER BY created_at DESC LIMIT 20");
                                    if ($recent_handovers && $recent_handovers->num_rows > 0):
                                        while($h = $recent_handovers->fetch_assoc()):
                                ?>
                                <tr>
                                    <td class="py-3 px-4 font-medium"><?php echo htmlspecialchars($h['receipt_no']); ?></td>
                                    <td class="py-3 px-4 font-bold text-royalblue"><?php echo htmlspecialchars($h['class_name']); ?></td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium"><?php echo htmlspecialchars($h['leader_name']); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($h['leader_phone']); ?></div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="font-bold text-green-600">&#8377;<?php echo number_format($h['amount'], 2); ?></span>
                                        <div class="text-xs text-gray-500">For <?php echo htmlspecialchars($h['handover_month']); ?></div>
                                    </td>
                                    <td class="py-3 px-4 text-xs text-gray-500"><?php echo date('d M Y, h:i A', strtotime($h['created_at'])); ?></td>
                                    <td class="py-3 px-4">
                                        <a href="print_handover_receipt.php?id=<?php echo $h['id']; ?>" target="_blank" class="bg-indigo-100 hover:bg-indigo-200 text-indigo-700 text-xs px-3 py-1 rounded font-bold transition flex items-center inline-flex gap-1">
                                            <i class="fa-solid fa-print"></i> Print
                                        </a>
                                    </td>
                                </tr>
                                <?php
                                        endwhile;
                                    else:
                                ?>
                                <tr>
                                    <td colspan="6" class="py-8 text-center text-gray-500">No class handovers recorded yet.</td>
                                </tr>
                                <?php
                                    endif;
                                } else {
                                ?>
                                <tr>
                                    <td colspan="6" class="py-8 text-center text-red-500">class_handovers table is missing! Please ask developer to create it.</td>
                                </tr>
                                <?php } ?>
                            </tbody>
                            </table>
                        </div>
                    </div>

                    <h3 class="text-lg font-bold text-gray-900 mt-8 mb-4">Recent Individual Verifications</h3>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-3 items-center justify-between bg-gray-50">
                            <select x-model="selectedClass" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                <option>All Classes</option>
                                <?php foreach($classes as $c): ?>
                                <option><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="relative w-full sm:w-80">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search donor, receiver, receipt..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg outline-none">
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-gray-50 text-gray-500 text-sm">
                                    <th class="py-3 px-4 font-semibold">Donor Details</th>
                                    <th class="py-3 px-4 font-semibold">Amount & Month</th>
                                    <th class="py-3 px-4 font-semibold">Receiver</th>
                                    <th class="py-3 px-4 font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php
                                $verified_donations = $conn->query("SELECT d.*, r.name as receiver_name, r.class_name FROM donations d JOIN receivers r ON d.receiver_id = r.id WHERE d.is_verified = 1 ORDER BY d.created_at DESC LIMIT 50");
                                if ($verified_donations && $verified_donations->num_rows > 0):
                                    while($v = $verified_donations->fetch_assoc()):
                                        $verify_blob = strtolower($v['receipt_no'].' '.$v['donor_name'].' '.$v['receiver_name'].' '.$v['class_name']);
                                ?>
                                <tr x-show="(selectedClass === 'All Classes' || selectedClass === '<?php echo addslashes($v['class_name']); ?>') && '<?php echo addslashes($verify_blob); ?>'.includes(searchQuery.toLowerCase())">
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-gray-900"><?php echo htmlspecialchars($v['donor_name'] ?? 'Unknown'); ?></div>
                                        <div class="text-xs text-gray-500"><?php echo date('d M Y, h:i A', strtotime($v['created_at'])); ?></div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="font-bold text-gray-900">&#8377;<?php echo number_format($v['amount'], 2); ?></span>
                                        <div class="text-xs text-gray-500">For <?php echo htmlspecialchars($v['donation_month']); ?></div>
                                    </td>
                                    <td class="py-3 px-4 font-medium"><?php echo htmlspecialchars($v['receiver_name']); ?>
                                        <div class="text-xs text-gray-500"><?php echo htmlspecialchars($v['class_name']); ?></div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <button @click="unverify(<?php echo $v['id']; ?>)" class="bg-red-100 hover:bg-red-200 text-red-600 text-xs px-2 py-1 rounded font-bold transition flex items-center gap-1">
                                            <i class="fa-solid fa-undo"></i> Unverify
                                        </button>
                                    </td>
                                </tr>
                                <?php
                                    endwhile;
                                else:
                                ?>
                                <tr>
                                        <td colspan="4" class="py-12 text-center text-gray-500">
                                        <p>No recent verifications.</p>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- DONORS DIRECTORY TAB -->
                <div x-show="currentTab === 'donors'" x-transition style="display: none;"
                    @open-month-receipt.window="monthReceiptData = $event.detail; monthReceiptModalOpen = true; receiptImageUrl = ''; generateReceiptImage(monthReceiptData).then(url => receiptImageUrl = url).catch(e => { alert('Error generating receipt: ' + e.message); monthReceiptModalOpen = false; });"
                    @open-renew-modal.window="openRenewAdmin($event.detail.receiver_id, $event.detail.name, $event.detail.phone, $event.detail.whatsapp, $event.detail.plan, $event.detail.paidMonths)" 
                    @refresh-donors.window="loadClass(selectedClass, true)"
                     x-data="{ 
                         loadingMore: false,
                         selectedClass: '<?php echo addslashes($classes[0] ?? ""); ?>',
                         loadedClass: '',
                         loadClass(className, isSilent = false) {
                             if (this.loadingMore) return;
                             if (this.loadedClass === className && !isSilent) return;
                             this.loadingMore = true;
                             let table = this.$refs.table;
                             if (table && !isSilent) {
                                 table.querySelectorAll('tbody.donor-group, #table-spinner').forEach(el => el.remove());
                                 table.insertAdjacentHTML('beforeend', '<tbody id=\'table-spinner\'><tr><td colspan=\'9\' class=\'py-12 text-center text-gray-400\'><i class=\'fa-solid fa-spinner fa-spin text-4xl mb-3 text-indigo-500\'></i><p class=\'mt-2 font-bold\'>Loading donors list...</p></td></tr></tbody>');
                             }
                             window.donorPayments = {};
                             window.donorLatestRow = {};
                             let fd = new FormData();
                             fd.append('class_name', className);
                             fetch('api_load_admin_donors.php', { method: 'POST', body: fd })
                             .then(async r => {
                                 const text = await r.text();
                                 let data;
                                 try {
                                     data = JSON.parse(text);
                                 } catch (e) {
                                     throw new Error('Invalid JSON from api_load_admin_donors.php: ' + text.slice(0, 200));
                                 }
                                 if (!r.ok || data.success === false) {
                                     throw new Error(data.message || ('Request failed with HTTP ' + r.status));
                                 }
                                 return data;
                             })
                             .then(data => {
                                 if (table) {
                                     const spinner = table.querySelector('#table-spinner');
                                     if (spinner) spinner.remove();
                                     if (isSilent) {
                                         table.querySelectorAll('tbody.donor-group').forEach(el => el.remove());
                                     }
                                     if(data.html) {
                                         table.insertAdjacentHTML('beforeend', data.html);
                                         window.donorPayments = data.payments || {};
                                         window.donorLatestRow = data.latestRow || {};
                                     } else if (!isSilent) {
                                         table.insertAdjacentHTML('beforeend', '<tbody id=\'table-spinner\'><tr><td colspan=\'9\' class=\'py-12 text-center text-gray-400\'><i class=\'fa-solid fa-inbox text-4xl mb-3 text-gray-200\'></i><p class=\'mt-2\'>No donors found for this class</p></td></tr></tbody>');
                                     }
                                 }
                                 this.loadedClass = className;
                                 this.loadingMore = false;
                                 
                                 this.$nextTick(() => {
                                     const expandedDkey = sessionStorage.getItem('expandedDkey');
                                     if (expandedDkey && table) {
                                         const tbodies = Array.from(table.querySelectorAll('tbody.donor-group'));
                                         const targetTbody = tbodies.find(tb => {
                                             const name = tb.getAttribute('data-donor-name') || '';
                                             const phone = tb.getAttribute('data-donor-phone') || '';
                                             const dkey = (name.toLowerCase().trim() + '_' + phone.replace(/\D+/g, ''));
                                             return dkey === expandedDkey;
                                         });
                                         if (targetTbody) {
                                             targetTbody.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                         }
                                     }
                                 });
                             })
                             .catch(e => {
                                 console.error('Failed to load donors', e);
                                 if (table) {
                                     const spinner = table.querySelector('#table-spinner');
                                     if (spinner) spinner.remove();
                                     if (!isSilent) {
                                         table.insertAdjacentHTML('beforeend', '<tbody id=\'table-spinner\'><tr><td colspan=\'9\' class=\'py-12 text-center text-red-400\'><i class=\'fa-solid fa-triangle-exclamation text-4xl mb-3\'></i><p class=\'mt-2\'>Error loading donors. Please try again.</p></td></tr></tbody>');
                                     }
                                 }
                                 this.loadingMore = false;
                             });
                         },
                        init() {
                            if (this.selectedClass) {
                                this.loadClass(this.selectedClass);
                            }
                            window.addEventListener('open-renew-modal', (e) => {
                                const d = e.detail;
                                this.openRenewAdmin(d.receiver_id, d.name, d.phone, d.whatsapp, d.plan, d.paidMonths);
                            });
                        },
                        searchQuery: '', 
                        shouldShowRow(dkey, status, plan, isVerified) {
                            const dkeyStr = dkey || '';
                            const statusStr = status || '';
                            const planStr = plan || '';
                            const isVerifiedBool = !!isVerified;

                            if (this.filterPlan !== 'All') {
                                const p = this.filterPlan;
                                if (p === '10 Month') {
                                    const has10Month = planStr.includes('10 Months') || planStr.includes('All Months');
                                    if (!has10Month) return false;
                                } else if (p === 'One Time') {
                                    const isOneTime = planStr.includes('One Time') || planStr === '';
                                    if (!isOneTime) return false;
                                } else {
                                    if (!planStr.includes(p)) return false;
                                }
                            }

                            const payments = (window.donorPayments || {})[dkeyStr] || {};
                            
                            if (this.filterMonth === 'All') {
                                if (this.filterStatus === 'All') {
                                    return true;
                                }
                                if (this.filterStatus === 'Verified') {
                                    return isVerifiedBool || Object.values(payments).includes('verified');
                                }
                                if (this.filterStatus === 'Unverified') {
                                    return !isVerifiedBool || Object.values(payments).includes('unverified');
                                }
                                if (this.filterStatus === 'Pending') {
                                    return !['Received', 'Handed Over'].includes(statusStr);
                                }
                            } else {
                                const monthStatus = payments[this.filterMonth];
                                
                                if (this.filterStatus === 'All') {
                                    return !!monthStatus;
                                }
                                if (this.filterStatus === 'Verified') {
                                    return monthStatus === 'verified';
                                }
                                if (this.filterStatus === 'Unverified') {
                                    return monthStatus === 'unverified';
                                }
                                if (this.filterStatus === 'Pending') {
                                    if (planStr.includes('One Time') || planStr === '') return false;
                                    return !monthStatus;
                                }
                            }
                            return true;
                        },
                        filterStatus: 'All',
                        filterPlan: 'All',
                        filterMonth: 'All',
                        sortOrder: 'Default',
                        monthReceiptModalOpen: false,
                        monthReceiptData: {},
                        receiptImageUrl: '',
                        editPaymentModalOpen: false,
                        editFormData: { id: '', name: '', phone: '', whatsapp: '', address: '', plan: '', amount: '', months: [] },
                        editReceipt(receipt) {
                            this.editFormData.id = receipt.id;
                            this.editFormData.name = receipt.donor_name || '';
                            this.editFormData.phone = receipt.donor_phone || '';
                            this.editFormData.whatsapp = receipt.donor_whatsapp || '';
                            this.editFormData.address = receipt.donor_address || '';
                            this.editFormData.plan = receipt.month_plan || '';
                            this.editFormData.amount = receipt.amount || '';
                            const rawMonths = receipt.donation_month || '';
                            if (rawMonths === '10 Months' || rawMonths === 'All Months') {
                                this.editFormData.months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                            } else {
                                this.editFormData.months = rawMonths.split(',').map(m => m.trim()).filter(m => m !== '');
                            }
                            this.monthReceiptModalOpen = false;
                            this.editPaymentModalOpen = true;
                        },
                        submitEditPayment() {
                            if (!this.editFormData.name) { alert('Please enter donor name.'); return; }
                            if (this.editFormData.months.length === 0) { alert('Please select at least one month.'); return; }
                            if (!this.editFormData.amount) { alert('Please enter amount.'); return; }
                            
                            const fd = new FormData();
                            fd.append('donation_id', this.editFormData.id);
                            fd.append('donor_name', this.editFormData.name);
                            fd.append('donor_phone', this.editFormData.phone);
                            fd.append('donor_whatsapp', this.editFormData.whatsapp);
                            fd.append('donor_address', this.editFormData.address);
                            fd.append('month_plan', this.editFormData.plan);
                            fd.append('amount', this.editFormData.amount);
                            fd.append('donation_month', this.editFormData.months.join(', '));
                            
                            fetch('api_edit_donation.php', { method: 'POST', body: fd })
                                .then(r => r.json())
                                .then(res => {
                                    if (res.success) {
                                        this.editPaymentModalOpen = false;
                                        window.dispatchEvent(new CustomEvent('refresh-donors'));
                                    } else {
                                        alert(res.message);
                                    }
                                });
                        },
                        deleteReceipt(receipt) {
                            if (confirm('Are you sure you want to permanently delete this payment? This action cannot be undone.')) {
                                const fd = new FormData();
                                fd.append('donation_id', receipt.id);
                                fetch('api_delete_donation.php', { method: 'POST', body: fd })
                                    .then(r => r.json())
                                    .then(res => {
                                        if (res.success) {
                                            this.monthReceiptModalOpen = false;
                                            window.dispatchEvent(new CustomEvent('refresh-donors'));
                                        } else {
                                            alert(res.message);
                                        }
                                    });
                            }
                        },
                        editPaymentModalOpen: false,
                        editFormData: { id: '', name: '', phone: '', whatsapp: '', address: '', plan: '', amount: '', months: [] },
                        editReceipt(receipt) {
                            this.editFormData.id = receipt.id;
                            this.editFormData.name = receipt.donor_name || '';
                            this.editFormData.phone = receipt.donor_phone || '';
                            this.editFormData.whatsapp = receipt.donor_whatsapp || '';
                            this.editFormData.address = receipt.donor_address || '';
                            this.editFormData.plan = receipt.month_plan || '';
                            this.editFormData.amount = receipt.amount || '';
                            const rawMonths = receipt.donation_month || '';
                            if (rawMonths === '10 Months' || rawMonths === 'All Months') {
                                this.editFormData.months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                            } else {
                                this.editFormData.months = rawMonths.split(',').map(m => m.trim()).filter(m => m !== '');
                            }
                            this.monthReceiptModalOpen = false;
                            this.editPaymentModalOpen = true;
                        },
                        submitEditPayment() {
                            if (!this.editFormData.name) { alert('Please enter donor name.'); return; }
                            if (this.editFormData.months.length === 0) { alert('Please select at least one month.'); return; }
                            if (!this.editFormData.amount) { alert('Please enter amount.'); return; }
                            
                            const fd = new FormData();
                            fd.append('donation_id', this.editFormData.id);
                            fd.append('donor_name', this.editFormData.name);
                            fd.append('donor_phone', this.editFormData.phone);
                            fd.append('donor_whatsapp', this.editFormData.whatsapp);
                            fd.append('donor_address', this.editFormData.address);
                            fd.append('month_plan', this.editFormData.plan);
                            fd.append('amount', this.editFormData.amount);
                            fd.append('donation_month', this.editFormData.months.join(', '));
                            
                            fetch('api_edit_donation.php', { method: 'POST', body: fd })
                                .then(r => r.json())
                                .then(res => {
                                    if (res.success) {
                                        this.editPaymentModalOpen = false;
                                        window.dispatchEvent(new CustomEvent('refresh-donors'));
                                    } else {
                                        alert(res.message);
                                    }
                                });
                        },
                        deleteReceipt(receipt) {
                            if (confirm('Are you sure you want to permanently delete this payment? This action cannot be undone.')) {
                                const fd = new FormData();
                                fd.append('donation_id', receipt.id);
                                fetch('api_delete_donation.php', { method: 'POST', body: fd })
                                    .then(r => r.json())
                                    .then(res => {
                                        if (res.success) {
                                            this.monthReceiptModalOpen = false;
                                            window.dispatchEvent(new CustomEvent('refresh-donors'));
                                        } else {
                                            alert(res.message);
                                        }
                                    });
                            }
                        },
                        cols: { slno: true, receipt: true, donor: true, plan: true, place: true, campaigner: true, amount: true, status: true },
                        sortRows() {
                            let table = this.$refs.table;
                            let groups = Array.from(table.querySelectorAll('tbody.donor-group'));
                            if (this.sortOrder === 'High to Low') {
                                groups.sort((a, b) => parseFloat(b.dataset.amount) - parseFloat(a.dataset.amount));
                            } else {
                                groups.sort((a, b) => parseInt(a.dataset.index) - parseInt(b.dataset.index));
                            }
                            groups.forEach(g => table.appendChild(g));
                        },
                        toggleVerifyReceiptFromModal(id, event, isUnverify = false) {
                            if (!confirm(isUnverify ? 'Are you sure you want to unverify this receipt?' : 'Are you sure you want to verify this receipt?')) return;
                            
                            const btn = event.currentTarget;
                            const originalText = btn.innerHTML;
                            btn.innerHTML = `<i class='fa-solid fa-spinner fa-spin'></i> ` + (isUnverify ? 'Unverifying...' : 'Verifying...');
                            btn.disabled = true;

                            let fd = new FormData();
                            fd.append('donation_id', id);
                            fd.append('action', 'verify');
                            if (this.monthReceiptData.donation_month_full && this.monthReceiptData.donation_month_full !== 'One Time Payment' && this.monthReceiptData.donation_month_full !== '') {
                                fd.append('month', this.monthReceiptData.donation_month_full);
                            }
                            if (isUnverify) {
                                fd.append('unverify', 1);
                            }
                            
                            fetch('api_verify_receipt.php', { method: 'POST', body: fd })
                                .then(r => r.json())
                                .then(res => {
                                    if (res.success) {
                                        alert(isUnverify ? 'Receipt unverified successfully!' : 'Receipt verified successfully!');
                                        this.monthReceiptModalOpen = false;
                                        window.dispatchEvent(new CustomEvent('refresh-donors'));
                                    } else {
                                        alert('Error: ' + res.message);
                                        btn.innerHTML = originalText;
                                        btn.disabled = false;
                                    }
                                });
                        },
                        exportData(type) {
                            let table = this.$refs.table;
                            let groups = Array.from(table.querySelectorAll('tbody.donor-group'));
                            
                            let data = [];
                            let headers = [];
                            if(this.cols.slno) headers.push('Sl No');
                            if(this.cols.receipt) headers.push('Receipt');
                            if(this.cols.donor) headers.push('Donor & Contact');
                            if(this.cols.plan) headers.push('Plan');
                            if(this.cols.place) headers.push('Place');
                            if(this.cols.campaigner) headers.push('Campaigner');
                            if(this.cols.amount) headers.push('Amount');
                            if(this.cols.status) headers.push('Status');
                            data.push(headers);
                            
                            groups.forEach(g => {
                                if (g.style.display !== 'none') {
                                    let row = g.querySelector('tr.donor-row');
                                    if(row && row.children.length > 1) {
                                        let rowData = [];
                                        let offset = this.cols.slno ? 1 : 0;
                                        if(this.cols.slno) rowData.push(row.children[0].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.receipt) rowData.push(row.children[offset].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.donor) rowData.push(row.children[offset+1].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.plan) rowData.push(row.children[offset+2].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.place) rowData.push(row.children[offset+3].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.campaigner) rowData.push(row.children[offset+4].innerText.replace(/\n/g, ' ').trim());
                                        if(this.cols.amount) rowData.push(row.children[offset+5].innerText.replace(/[^\d.-]/g, '').trim());
                                        if(this.cols.status) rowData.push(row.children[offset+6].innerText.replace(/\n/g, ' ').trim());
                                        data.push(rowData);
                                    }
                                }
                            });
                            
                            if(type === 'excel') {
                                let csvContent = data.map(e => e.map(item => '\x22' + (item || '').toString().replace(/\x22/g, '\x22\x22') + '\x22').join(',')).join('\n');
                                const blob = new Blob([csvContent], { type: 'text/csv' });
                                const url = URL.createObjectURL(blob);
                                const a = document.createElement('a');
                                a.href = url;
                                a.download = 'AL_MAHABAH_Donors_Directory.csv';
                                document.body.appendChild(a);
                                a.click();
                                document.body.removeChild(a);
                            } else if(type === 'pdf') {
                                const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                                const doc = new jsPDF({ orientation: 'landscape' });
                                doc.text('AL MAHABAH Donors Directory', 14, 15);
                                
                                let columnStyles = {};
                                headers.forEach((h, idx) => {
                                    let term = h.toLowerCase().trim();
                                    if (['sl no', 'slno', 'status', 'hn', 'date', 'receipt'].includes(term)) {
                                        columnStyles[idx] = { halign: 'center' };
                                    } else if (['amount', 'collected amount', 'value'].includes(term)) {
                                        columnStyles[idx] = { halign: 'right' };
                                    } else {
                                        columnStyles[idx] = { halign: 'left' };
                                    }
                                });

                                doc.autoTable({
                                    head: [data[0]],
                                    body: data.slice(1),
                                    startY: 22,
                                    theme: 'grid',
                                    styles: {
                                        fontSize: 8.5,
                                        cellPadding: 4,
                                        valign: 'middle',
                                        overflow: 'linebreak',
                                        lineColor: [226, 232, 240],
                                        lineWidth: 0.5
                                    },
                                    headStyles: {
                                        fillColor: [30, 41, 59],
                                        textColor: [255, 255, 255],
                                        fontSize: 9.5,
                                        fontStyle: 'bold',
                                        halign: 'center'
                                    },
                                    columnStyles: columnStyles,
                                    alternateRowStyles: {
                                        fillColor: [248, 250, 252]
                                    }
                                });
                                doc.save('AL_MAHABAH_Donors_Directory.pdf');
                            } else if(type === 'whatsapp') {
                                let text = `*AL MAHABAH Donors Directory*\n`;
                                let now = new Date();
                                let dateStr = now.toLocaleDateString('en-GB', {day: '2-digit', month: '2-digit', year: '2-digit'}).replace(/\//g, '-');
                                let timeStr = now.toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit', hour12: true}).toLowerCase();
                                text += `📅_${dateStr}  | 🕒${timeStr}_\n_______________________\n\n`;
                                
                                let bodyLines = data.slice(1).map(row => {
                                    return row.map((val, i) => {
                                        if (headers[i] === 'Donor & Contact' || headers[i] === 'Amount' || headers[i] === 'Status') {
                                            return `*${val}*`;
                                        }
                                        return val;
                                    }).join(' | ');
                                });
                                text += bodyLines.join('\n\n');
                                
                                text += `\n\n*#Al Mahabah*\n> Finance Directorate \n> ihyaussunna students union\n`;
                                
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Data copied to clipboard! You can now paste it in WhatsApp.');
                                }).catch(err => {
                                    alert('Failed to copy data for WhatsApp.');
                                });
                            } else if(type === 'copy') {
                                let text = data.map(row => row.join('\t')).join('\n');
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Table data copied to clipboard!');
                                }).catch(err => {
                                    alert('Failed to copy data.');
                                });
                            }
                        },
                        editDonorAmount(id, name, amount, event) {
                            let newAmount = prompt(`Enter new amount for ${name}:`, amount);
                            if (newAmount !== null && !isNaN(newAmount) && parseFloat(newAmount) >= 0) {
                                fetch('api_edit_donation_amount.php', { 
                                    method: 'POST', 
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify({ donation_id: id, amount: newAmount }) 
                                })
                                .then(r => r.json())
                                .then(d => {
                                    if(d.success) location.reload();
                                    else alert('Error: ' + d.message);
                                });
                            }
                        },
                        renewModalOpen: false,
                        renewData: { receiver_id: '', name: '', phone: '', whatsapp: '', plan: '', amount: '', month: '', paidMonths: [] },
                        openRenewAdmin(receiver_id, name, phone, whatsapp, plan, paidMonths) {
                            let defaultAmt = '';
                            if(plan.includes('1000')) defaultAmt = '1000';
                            else if(plan.includes('500')) defaultAmt = '500';
                            else if(plan.includes('200')) defaultAmt = '200';
                            else if(plan.includes('100')) defaultAmt = '100';
                            
                            this.renewData = { 
                                receiver_id, name, phone, whatsapp, plan, 
                                amount: defaultAmt, month: '', 
                                paidMonths: (paidMonths || '').split(',').map(m => m.trim())
                            };
                            this.renewModalOpen = true;
                        },
                        getAvailableMonths() {
                            const all = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                            const names = {
                                'Jun': 'June', 'Jul': 'July', 'Aug': 'August', 'Sep': 'September',
                                'Oct': 'October', 'Nov': 'November', 'Dec': 'December',
                                'Jan': 'January', 'Feb': 'February', 'Mar': 'March'
                            };
                            const paid = this.renewData.paidMonths || [];
                            return all.filter(m => !paid.includes(m)).map(m => ({ value: m, label: names[m] }));
                        },
                        saveRenew() {
                            if (!this.renewData.amount || !this.renewData.month) {
                                alert('Please enter amount and month');
                                return;
                            }
                            const fd = new FormData();
                            fd.append('donor_name', this.renewData.name);
                            fd.append('donor_phone', this.renewData.phone);
                            fd.append('donor_whatsapp', this.renewData.whatsapp);
                            fd.append('month_plan', this.renewData.plan);
                            fd.append('amount', this.renewData.amount);
                            fd.append('donation_month', this.renewData.month);
                            fd.append('receiver_id', this.renewData.receiver_id);
                            
                            fetch('api_renew_donation.php', { method: 'POST', body: fd })
                            .then(r => r.json())
                            .then(d => {
                                if (d.success) {
                                    alert('Renewed successfully!');
                                    this.renewModalOpen = false;
                                    window.dispatchEvent(new CustomEvent('refresh-donors'));
                                } else {
                                    alert('Error: ' + d.message);
                                }
                            });
                        }
                     }">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">Donors Directory</h2>
                            <p class="text-sm text-gray-500 mt-1">Every donor grouped with contact, place, receiver, and total support.</p>
                        </div>
                        <div x-data="{ showDownloadModal: false }" class="relative w-full sm:w-auto">
                            <button @click="showDownloadModal = true" class="w-full sm:w-auto justify-center bg-blue-600 text-white hover:bg-blue-700 text-sm px-4 py-2 flex items-center gap-2 rounded-lg font-bold shadow-sm transition-colors" style="background-color: #2563eb; color: white;">
                                <i class="fa-solid fa-download"></i> Download Report
                            </button>
                            <div x-show="showDownloadModal" @click.away="showDownloadModal = false" class="absolute right-0 mt-2 w-64 bg-white rounded-lg shadow-xl border border-gray-100 p-4 z-50 text-left" style="display: none;">
                                <h4 class="font-bold text-gray-900 mb-2">Select fields:</h4>
                                <div class="space-y-2 mb-4 text-sm">
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.receipt" class="rounded text-royalblue"> Receipt</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.donor" class="rounded text-royalblue"> Donor Details</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.plan" class="rounded text-royalblue"> Plan & Months</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.place" class="rounded text-royalblue"> Place</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.campaigner" class="rounded text-royalblue"> Campaigner</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.amount" class="rounded text-royalblue"> Amount</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.status" class="rounded text-royalblue"> Status</label>
                                </div>
                                <div class="flex flex-col gap-2">
                                    <div class="flex gap-2">
                                        <button @click="exportData('excel'); showDownloadModal = false" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-excel mr-1"></i> CSV</button>
                                        <button @click="exportData('pdf'); showDownloadModal = false" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-pdf mr-1"></i> PDF</button>
                                    </div>
                                    <button @click="exportData('copy'); showDownloadModal = false" class="bg-gray-800 hover:bg-black text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-solid fa-table mr-1"></i> Copy as Table</button>
                                    <button @click="exportData('whatsapp'); showDownloadModal = false" class="bg-[#25D366] hover:bg-[#128C7E] text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-brands fa-whatsapp mr-1"></i> Copy for WhatsApp</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-3 items-center justify-between bg-cyan-50/50">
                            <div class="flex flex-wrap gap-3 items-center w-full sm:w-auto flex-1">
                                <select x-model="selectedClass" @change="loadClass(selectedClass)" class="text-sm border-gray-200 rounded-lg text-gray-700 bg-white px-3 py-2 outline-none border font-bold">
                                    <?php foreach($classes as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span x-show="loadingMore" style="display: none;" class="text-xs text-gray-400 flex items-center gap-1 font-semibold"><i class="fa-solid fa-spinner fa-spin"></i> Loading...</span>
                                
                                <select x-model="filterStatus" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                    <option value="All">All Status</option>
                                    <option value="Verified">Verified</option>
                                    <option value="Unverified">Unverified</option>
                                    <option value="Pending">Pending (Not Given)</option>
                                </select>

                                <select x-model="filterMonth" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                    <option value="All">All Months</option>
                                    <option value="Jun">June</option>
                                    <option value="Jul">July</option>
                                    <option value="Aug">August</option>
                                    <option value="Sep">September</option>
                                    <option value="Oct">October</option>
                                    <option value="Nov">November</option>
                                    <option value="Dec">December</option>
                                    <option value="Jan">January</option>
                                    <option value="Feb">February</option>
                                    <option value="Mar">March</option>
                                </select>

                                <select x-model="filterPlan" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                    <option value="All">All Plans</option>
                                    <option value="10 Month">10 Month Completed</option>
                                    <option value="100">100/Month</option>
                                    <option value="200">200/Month</option>
                                    <option value="500">500/Month</option>
                                    <option value="1000">1000/Month</option>
                                    <option value="One Time">One Time Payment</option>
                                </select>

                                <select x-model="sortOrder" @change="sortRows" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border">
                                    <option value="Default">Default Sort</option>
                                    <option value="High to Low">High to Low Amount</option>
                                </select>
                            </div>
                            
                            <div class="relative w-full sm:w-80">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search donor..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg outline-none">
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm donors-table" x-ref="table">
                                <thead>
                                    <tr class="bg-white text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-6 font-bold w-12 text-center">Sl No</th>
                                        <th class="py-4 px-6 font-bold">Receipt</th>
                                        <th class="py-4 px-6 font-bold">Donor & Contact</th>
                                        <th class="py-4 px-6 font-bold text-center">Plan</th>
                                        <th class="py-4 px-6 font-bold">Place</th>
                                        <th class="py-4 px-6 font-bold">Campaigner</th>
                                        <th class="py-4 px-6 font-bold text-right">Amount</th>
                                        <th class="py-4 px-6 font-bold text-center">Status</th>
                                        <th class="py-4 px-6 font-bold text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody id=\'table-spinner\'>
                                    <tr>
                                        <td colspan="9" class="py-12 text-center text-gray-400">
                                            <i class=\'fa-solid fa-spinner fa-spin text-4xl mb-3 text-indigo-500\'></i>
                                            <p class="mt-2 font-bold">Loading donors list...</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Admin Renew Modal -->
                    <div x-show="renewModalOpen" class="fixed inset-0 z-[100] bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="renewModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-md mx-auto overflow-hidden shadow-2xl text-left">
                            <div class="bg-indigo-600 p-4 flex justify-between items-center text-white">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-arrows-rotate mr-2"></i>Renew Donation</h3>
                                <button @click="renewModalOpen = false" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-6">
                                <p class="text-sm text-gray-500 mb-4">Renewing plan for <strong class="text-gray-900" x-text="renewData.name"></strong> (<span x-text="renewData.plan || 'No Plan'"></span>).</p>
                                <div class="mb-4">
                                    <label class="block text-sm font-bold text-gray-700 mb-1">Amount (&#8377;)</label>
                                    <input type="number" x-model="renewData.amount" class="w-full border border-gray-200 rounded-lg px-3 py-2 outline-none focus:border-indigo-500" placeholder="Enter amount">
                                </div>
                                <div class="mb-6">
                                    <label class="block text-sm font-bold text-gray-700 mb-1">Month of Payment</label>
                                    <select x-model="renewData.month" class="w-full border border-gray-200 rounded-lg px-3 py-2 outline-none focus:border-indigo-500">
                                        <option value="">Select Month</option>
                                        <template x-for="m in getAvailableMonths()" :key="m.value">
                                            <option :value="m.value" x-text="m.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <div class="flex justify-end gap-3">
                                    <button @click="renewModalOpen = false" class="px-4 py-2 text-sm font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition">Cancel</button>
                                    <button @click="saveRenew()" class="px-4 py-2 text-sm font-bold text-white bg-green-500 hover:bg-green-600 rounded-lg shadow-md transition flex items-center gap-2"><i class="fa-solid fa-check"></i> Save Renew</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Month Receipt Modal -->
                    <div x-show="monthReceiptModalOpen" class="fixed inset-0 z-[100] bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="monthReceiptModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-sm mx-auto overflow-hidden shadow-2xl relative max-h-[95vh] flex flex-col">
                            <div class="bg-indigo-600 p-4 text-center text-white flex-shrink-0">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-receipt mr-2"></i>Receipt Details</h3>
                                <button @click="monthReceiptModalOpen = false" class="absolute top-4 right-4 text-white/80 hover:text-white transition"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-4 sm:p-6 overflow-y-auto">
                                <div id="receipt-capture-admin" class="bg-indigo-50/20 rounded-2xl overflow-hidden shadow-inner mb-6 border border-indigo-100/40 relative">
                                    <div x-show="!receiptImageUrl" class="py-20 text-center text-indigo flex flex-col items-center justify-center">
                                        <div class="w-16 h-16 mx-auto rounded-full bg-indigo-50 border border-indigo-100/40 flex items-center justify-center text-indigo mb-4 animate-spin-slow">
                                            <i class="fa-solid fa-circle-notch text-3xl"></i>
                                        </div>
                                        <p class="text-sm font-black tracking-wide">Generating receipt poster...</p>
                                    </div>
                                    <img x-show="receiptImageUrl" :src="receiptImageUrl" alt="Generated receipt poster" class="w-full h-auto block rounded-2xl shadow-md border border-white">
                                </div>
                                
                                <div class="mb-5 rounded-xl border border-indigo-100 bg-indigo-50/50 p-3 text-sm text-gray-700" x-data="{ waCopied: false }">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div><span class="font-bold text-indigo">Receipt:</span> <span x-text="monthReceiptData.receipt_no || '-'"></span></div>
                                        <div><span class="font-bold text-indigo">Amount:</span> &#8377; <span x-text="parseFloat(monthReceiptData.amount || 0)"></span></div>
                                        <div><span class="font-bold text-indigo">Donor:</span> <span x-text="monthReceiptData.donor_name || '-'"></span></div>
                                        <div><span class="font-bold text-indigo">Date:</span> <span x-text="monthReceiptData.donation_date || '-'"></span></div>
                                        <div class="sm:col-span-2 flex justify-between items-center">
                                            <div><span class="font-bold text-indigo">WhatsApp:</span> <span x-text="monthReceiptData.donor_whatsapp || monthReceiptData.donor_phone || '-'"></span></div>
                                            <button x-show="monthReceiptData.donor_whatsapp || monthReceiptData.donor_phone" @click="navigator.clipboard.writeText(monthReceiptData.donor_whatsapp || monthReceiptData.donor_phone); waCopied = true; setTimeout(() => waCopied = false, 2000)" class="text-[11px] font-bold text-blue-700 bg-blue-100 border border-blue-200 px-2 py-1 rounded hover:bg-blue-200 transition-colors flex items-center gap-1">
                                                <i class="fa-regular" :class="waCopied ? 'fa-check text-green-600' : 'fa-copy'"></i> <span x-text="waCopied ? 'Copied' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 mt-6">
                                    <button @click="shareReceiptPoster(monthReceiptData)" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md hover:shadow-emerald-500/20 flex items-center justify-center gap-2 border border-emerald-500/20">
                                        <i class="fa-brands fa-whatsapp text-2xl"></i> Send Poster
                                    </button>
                                    <button @click="downloadReceiptPdf(monthReceiptData)" class="bg-gradient-primary hover:opacity-90 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md hover:shadow-indigo-500/20 flex items-center justify-center gap-2 border border-indigo-600/20">
                                        <i class="fa-solid fa-download text-lg"></i> Download PDF
                                    </button>
                                    <button x-show="monthReceiptData.is_verified == 0" @click="toggleVerifyReceiptFromModal(monthReceiptData.id, $event, false)" class="bg-amber-500 hover:bg-amber-600 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 border border-amber-600/20 sm:col-span-2 w-full mt-2">
                                        <i class="fa-solid fa-check-circle text-lg"></i> Verify Amount
                                    </button>
                                    <button x-show="monthReceiptData.is_verified == 1" @click="toggleVerifyReceiptFromModal(monthReceiptData.id, $event, true)" class="bg-red-500 hover:bg-red-600 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 border border-red-600/20 sm:col-span-2 w-full mt-2">
                                        <i class="fa-solid fa-xmark-circle text-lg"></i> Unverify Amount
                                    </button>
                                    <button @click="editReceipt(monthReceiptData)" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold py-3 px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-pen-to-square"></i> Edit Payment
                                    </button>
                                    <button @click="deleteReceipt(monthReceiptData)" class="bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 font-bold py-3 px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-trash"></i> Delete Payment
                                    </button>
                                    <button @click="editReceipt(monthReceiptData)" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-bold py-3 px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-pen-to-square"></i> Edit Payment
                                    </button>
                                    <button @click="deleteReceipt(monthReceiptData)" class="bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 font-bold py-3 px-4 rounded-xl transition shadow-sm flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-trash"></i> Delete Payment
                                    </button>
                                    <button @click="monthReceiptModalOpen = false" class="sm:col-span-2 w-full bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 px-4 rounded-xl transition shadow-sm mt-2">
                                        Close
                                    </button>
                                </div>
                            </div>
                        </div>

                    <!-- Edit Payment Modal -->
                    <div x-show="editPaymentModalOpen" class="fixed inset-0 z-[100] bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="editPaymentModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-md mx-auto overflow-hidden shadow-2xl relative max-h-[95vh] flex flex-col">
                            <div class="bg-indigo-600 p-4 text-center text-white flex-shrink-0">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-pen-to-square mr-2"></i>Edit Payment</h3>
                                <button @click="editPaymentModalOpen = false" class="absolute top-4 right-4 text-white/80 hover:text-white transition"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-6 overflow-y-auto space-y-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Donor Name *</label>
                                    <input type="text" x-model="editFormData.name" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="Donor Name">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Phone</label>
                                        <input type="text" x-model="editFormData.phone" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="Phone">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">WhatsApp *</label>
                                        <input type="text" x-model="editFormData.whatsapp" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="WhatsApp">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Address</label>
                                    <input type="text" x-model="editFormData.address" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="Address">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Plan</label>
                                        <input type="text" x-model="editFormData.plan" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="Plan e.g. 100/month">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Amount *</label>
                                        <input type="number" x-model="editFormData.amount" class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-indigo-500" placeholder="Amount">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Months Paid (Select all that apply) *</label>
                                    <div class="grid grid-cols-5 gap-2 mt-1">
                                        <template x-for="m in ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar']">
                                            <button type="button" @click="if(editFormData.months.includes(m)){ editFormData.months = editFormData.months.filter(x => x !== m) } else { editFormData.months.push(m) }"
                                                    class="py-1.5 border rounded-lg text-xs font-bold transition-all text-center"
                                                    :class="editFormData.months.includes(m) ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm' : 'border-gray-200 text-gray-600 bg-gray-50 hover:bg-gray-100'">
                                                <span x-text="m"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3 pt-4">
                                    <button @click="editPaymentModalOpen = false" class="w-full bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 px-4 rounded-xl transition shadow-sm">
                                        Cancel
                                    </button>
                                    <button @click="submitEditPayment()" class="w-full bg-gradient-primary text-white font-bold py-3 px-4 rounded-xl transition shadow-sm">
                                        Save Changes
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    </div>
                </div>

                <!-- CLASS RANKINGS TAB -->
                <div x-show="currentTab === 'class_rankings'" x-transition style="display: none;"
                     x-data="{ 
                        searchQuery: '', 
                        cols: { name: true, rec: true, coll: true, donors: true },
                        exportData(type) {
                            let table = document.getElementById('classStatsTable');
                            let rows = Array.from(table.querySelectorAll('tbody tr'));
                            if (this.searchQuery) {
                                rows = rows.filter(row => row.style.display !== 'none');
                            }
                            
                            let data = [];
                            let headers = [];
                            if(this.cols.rank) headers.push('Rank');
                            if(this.cols.name) headers.push('Class Name');
                            if(this.cols.rec) headers.push('Campaigners');
                            if(this.cols.coll) headers.push('Collected Amount');
                            if(this.cols.donors) headers.push('Donors');
                            data.push(headers);
                            
                            rows.forEach(row => {
                                if(row.children.length > 1) {
                                    let rowData = [];
                                    if(this.cols.rank) rowData.push(row.children[0].innerText.trim());
                                    if(this.cols.name) rowData.push(row.children[1].innerText.trim());
                                    if(this.cols.rec) rowData.push(row.children[2].innerText.trim());
                                    if(this.cols.coll) rowData.push(row.children[5].innerText.trim().replace(/[^\d.-]/g, ''));
                                    if(this.cols.donors) rowData.push(row.children[4].innerText.trim().split('\n')[1].replace(' Donors', ''));
                                    data.push(rowData);
                                }
                            });
                            
                            if(type === 'excel') {
                                let ws = XLSX.utils.aoa_to_sheet(data);
                                let wb = XLSX.utils.book_new();
                                XLSX.utils.book_append_sheet(wb, ws, 'Class Rankings');
                                XLSX.writeFile(wb, 'AL_MAHABAH_Class_Rankings.xlsx');
                            } else if(type === 'pdf') {
                                const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                                const doc = new jsPDF({ orientation: 'landscape' });
                                doc.text('AL MAHABAH Class Rankings', 14, 15);
                                let columnStyles = {};
                                if (typeof headers !== 'undefined') {
                                    headers.forEach((h, idx) => {
                                        let term = h.toLowerCase().trim();
                                        if (['sl no', 'slno', 'status', 'hn', 'date', 'receipt', 'rank', 'class rank', 'campaigners', 'donors'].includes(term)) {
                                            columnStyles[idx] = { halign: 'center' };
                                        } else if (['amount', 'collected amount', 'value'].includes(term)) {
                                            columnStyles[idx] = { halign: 'right' };
                                        } else {
                                            columnStyles[idx] = { halign: 'left' };
                                        }
                                    });
                                }

                                doc.autoTable({
                                    head: [data[0]],
                                    body: data.slice(1),
                                    startY: 22,
                                    theme: 'grid',
                                    styles: {
                                        fontSize: 8.5,
                                        cellPadding: 4,
                                        valign: 'middle',
                                        overflow: 'linebreak',
                                        lineColor: [226, 232, 240],
                                        lineWidth: 0.5
                                    },
                                    headStyles: {
                                        fillColor: [30, 41, 59],
                                        textColor: [255, 255, 255],
                                        fontSize: 9.5,
                                        fontStyle: 'bold',
                                        halign: 'center'
                                    },
                                    columnStyles: columnStyles,
                                    alternateRowStyles: {
                                        fillColor: [248, 250, 252]
                                    }
                                });
                                doc.save('AL_MAHABAH_Class_Rankings.pdf');
                            } else if(type === 'copy') {
                                let text = data.map(row => row.join('\t')).join('\n');
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Table data copied to clipboard! You can paste it into Excel or Word.');
                                }).catch(err => {
                                    alert('Failed to copy data. Please try again.');
                                });
                            } else if(type === 'whatsapp') {
                                let text = `*AL MAHABAH Class Rankings*\n`;
                                let now = new Date();
                                let dateStr = now.toLocaleDateString('en-GB', {day: '2-digit', month: '2-digit', year: '2-digit'}).replace(/\//g, '-');
                                let timeStr = now.toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit', hour12: true}).toLowerCase();
                                text += `Ã°Å¸â€œâ€¦_${dateStr}  | Ã¢ÂÂ±Ã¯Â¸Â${timeStr}_\n_______________________\n\n`;
                                
                                let bodyLines = data.slice(1).map(row => {
                                    return row.map((val, i) => {
                                        if (headers[i] === 'Rank' || headers[i] === 'Class Name' || headers[i] === 'Collected Amount') {
                                            return `*${val}*`;
                                        }
                                        return val;
                                    }).join(' | ');
                                });
                                text += bodyLines.join('\n\n');
                                
                                text += `\n\n*#Al Mahabah*\n> Finance Directorate \n> ihyaussunna students union\n`;
                                
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Data copied to clipboard! You can now paste it in WhatsApp.');
                                }).catch(err => {
                                    alert('Failed to copy data. Please try again.');
                                });
                            }
                        }
                     }">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                        <h2 class="text-2xl font-bold text-gray-900">Class Rankings & Progress</h2>
                        <div x-data="{ showDownloadModal3: false }" class="relative w-full sm:w-auto">
                            <button @click="showDownloadModal3 = true" class="w-full sm:w-auto justify-center bg-indigo text-white hover:bg-indigo-700 text-sm px-4 py-2 flex items-center gap-2 rounded-lg font-bold shadow-sm transition-colors">
                                <i class="fa-solid fa-download"></i> Download Report
                            </button>
                            <div x-show="showDownloadModal3" @click.away="showDownloadModal3 = false" class="absolute right-0 mt-2 w-64 bg-white rounded-lg shadow-xl border border-gray-100 p-4 z-50 text-left" style="display: none;">
                                <h4 class="font-bold text-gray-900 mb-2">Select fields to copy/download:</h4>
                                <div class="space-y-2 mb-4 text-sm">
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.name" class="rounded text-royalblue"> Class Name</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.rec" class="rounded text-royalblue"> Campaigners</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.coll" class="rounded text-royalblue"> Collected Amount</label>
                                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="cols.donors" class="rounded text-royalblue"> Donors</label>
                                </div>
                                <div class="flex flex-col gap-2">
                                    <div class="flex gap-2">
                                        <button @click="exportData('excel'); showDownloadModal3 = false" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-excel mr-1"></i> Excel</button>
                                        <button @click="exportData('pdf'); showDownloadModal3 = false" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-pdf mr-1"></i> PDF</button>
                                    </div>
                                    <button @click="exportData('copy'); showDownloadModal3 = false" class="bg-gray-800 hover:bg-black text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-solid fa-table mr-1"></i> Copy as Table</button>
                                    <button @click="exportData('whatsapp'); showDownloadModal3 = false" class="bg-[#25D366] hover:bg-[#128C7E] text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-brands fa-whatsapp mr-1"></i> Copy for WhatsApp</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-4 border-b border-gray-100 flex flex-wrap gap-4 items-center justify-between bg-gray-50/50">
                            <div class="relative w-full sm:w-80">
                                <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search class..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg focus:border-skyblue outline-none">
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse whitespace-nowrap min-w-[500px]" id="classStatsTable">
                                <thead>
                                    <tr class="bg-white text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-4 sm:px-6 font-bold">Rank</th>
                                        <th class="py-4 px-4 sm:px-6 font-bold">Class Name</th>
                                        <th class="py-4 px-4 sm:px-6 font-bold hidden sm:table-cell">Campaigners</th>
                                        <th class="py-4 px-4 sm:px-6 font-bold hidden md:table-cell">Target Donors</th>
                                        <th class="py-4 px-4 sm:px-6 font-bold hidden sm:table-cell">Achieved %</th>
                                        <th class="py-4 px-4 sm:px-6 font-bold">Collected Amount</th>
                                    </tr>
                                </thead>
                                <tbody class="text-sm divide-y divide-gray-50">
                                    <?php
                                    $class_stats_query = "
                                        SELECT r.class_name, 
                                               COUNT(DISTINCT r.id) as receivers, 
                                               COALESCE(SUM(d.amount), 0) as collected, 
                                               COUNT(d.id) as donors
                                        FROM receivers r 
                                        LEFT JOIN donations d ON r.id = d.receiver_id
                                        GROUP BY r.class_name
                                        ORDER BY (COUNT(d.id) / (COUNT(DISTINCT r.id) * 2)) DESC, collected DESC, r.class_name
                                    ";
                                    $class_stats_result = $conn->query($class_stats_query);
                                    $c_rank = 1;
                                    if($class_stats_result && $class_stats_result->num_rows > 0):
                                        while($crow = $class_stats_result->fetch_assoc()):
                                    ?>
                                    <?php
                                        $target_donors = $crow['receivers'] * 2;
                                        $max_target = $crow['receivers'] * 5;
                                        $achieved_percent = $target_donors > 0 ? min(100, round(($crow['donors'] / $target_donors) * 100, 1)) : 0;
                                        $max_achieved_percent = $max_target > 0 ? min(100, round(($crow['donors'] / $max_target) * 100, 1)) : 0;
                                    ?>
                                    <tr class="hover:bg-gray-50 transition-colors"
                                        x-show="'<?php echo strtolower(addslashes($crow['class_name'])); ?>'.includes(searchQuery.toLowerCase())">
                                        <td class="py-4 px-6">
                                            <span class="bg-indigo-100 text-indigo-700 text-xs font-bold px-2 py-1 rounded">#<?php echo $c_rank++; ?></span>
                                        </td>
                                        <td class="py-4 px-4 sm:px-6">
                                            <div class="font-bold text-gray-900 flex flex-wrap items-center gap-2">
                                                <?php echo htmlspecialchars($crow['class_name']); ?>
                                                <?php if($achieved_percent >= 100): ?>
                                                    <span class="inline-flex items-center gap-1 bg-yellow-100 text-yellow-800 text-[10px] px-2 py-0.5 rounded-full font-bold border border-yellow-200" title="Minimum Target Achieved">
                                                        <i class="fa-solid fa-medal"></i> Min Target
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-gray-600 mt-2 space-y-1 sm:hidden">
                                                <div>Campaigners: <?php echo $crow['receivers']; ?></div>
                                                <?php if ($achieved_percent < 100): ?>
                                                <div class="flex items-center gap-2">
                                                    <div class="w-16 bg-gray-200 rounded-full h-1.5">
                                                        <div class="bg-orange-400 h-1.5 rounded-full" style="width: <?php echo $achieved_percent; ?>%"></div>
                                                    </div>
                                                    <span class="font-bold text-gray-700"><?php echo $achieved_percent; ?>% min</span>
                                                </div>
                                                <?php else: ?>
                                                <div class="flex items-center gap-2">
                                                    <div class="w-16 bg-indigo-100 rounded-full h-1.5 border border-indigo-200">
                                                        <div class="bg-mint h-1.5 rounded-full" style="width: <?php echo $max_achieved_percent; ?>%"></div>
                                                    </div>
                                                    <span class="font-bold text-indigo"><?php echo $max_achieved_percent; ?>% max</span>
                                                </div>
                                                <?php endif; ?>
                                                <div><?php echo $crow['donors']; ?> / <?php echo $achieved_percent < 100 ? $target_donors : $max_target; ?> Donors</div>
                                            </div>
                                        </td>
                                        <td class="py-4 px-4 sm:px-6 text-gray-600 hidden sm:table-cell"><?php echo $crow['receivers']; ?></td>
                                        <td class="py-4 px-4 sm:px-6 font-bold text-gray-800 hidden md:table-cell">
                                            <div class="text-sm"><?php echo $achieved_percent < 100 ? $target_donors . ' (Min)' : $max_target . ' (Max)'; ?></div>
                                        </td>
                                        <td class="py-4 px-4 sm:px-6 hidden sm:table-cell">
                                            <?php if ($achieved_percent < 100): ?>
                                            <div class="flex items-center gap-2 mb-1">
                                                <div class="w-24 bg-gray-200 rounded-full h-2.5 shadow-inner">
                                                    <div class="bg-orange-400 h-2.5 rounded-full" style="width: <?php echo $achieved_percent; ?>%"></div>
                                                </div>
                                                <span class="text-xs font-bold text-gray-700" title="Min Target Progress"><?php echo $achieved_percent; ?>%</span>
                                            </div>
                                            <div class="text-[10px] text-gray-500 mt-1"><?php echo $crow['donors']; ?> / <?php echo $target_donors; ?> Donors</div>
                                            <?php else: ?>
                                            <div class="flex items-center gap-2 mb-1">
                                                <div class="w-24 bg-indigo-100 rounded-full h-2.5 border border-indigo-200">
                                                    <div class="bg-mint h-2.5 rounded-full" style="width: <?php echo $max_achieved_percent; ?>%"></div>
                                                </div>
                                                <span class="text-xs font-bold text-indigo" title="Max Target Progress"><?php echo $max_achieved_percent; ?>% max</span>
                                            </div>
                                            <div class="text-[10px] text-gray-500 mt-1"><?php echo $crow['donors']; ?> / <?php echo $max_target; ?> Donors</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-4 sm:px-6 font-bold text-green-600 align-top sm:align-middle">&#8377;<?php echo number_format($crow['collected'], 2); ?></td>
                                    </tr>
                                    <?php 
                                        endwhile;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="6" class="py-12 text-center text-gray-500">
                                            <i class="fa-solid fa-folder-open text-4xl mb-3 text-gray-300"></i>
                                            <p>No class statistical data to show.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- CLASS DASHBOARD TAB -->
                <div x-show="currentTab === 'class_dashboard'" x-transition style="display: none;">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Class Dashboards</h2>
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                        <?php if (empty($classes)): ?>
                            <div class="col-span-full text-center py-10 bg-white rounded-xl border border-gray-100">
                                <p class="text-gray-500">No classes found.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($classes as $c): ?>
                                <div class="group relative bg-white rounded-2xl p-5 flex flex-col justify-between border border-gray-100/80 shadow-[0_4px_20px_-4px_rgba(0,0,0,0.05)] hover:shadow-[0_8px_30px_-4px_rgba(79,70,229,0.15)] hover:-translate-y-1 transition-all duration-300 overflow-hidden cursor-pointer" onclick="window.open('dashboard-class.php?class=<?php echo urlencode($c); ?>', '_blank')">
                                    <!-- Decorative Background Blobs -->
                                    <div class="absolute -right-6 -top-6 w-24 h-24 bg-gradient-to-br from-skyblue to-white rounded-full blur-2xl group-hover:scale-150 transition-transform duration-500 z-0"></div>
                                    <div class="absolute -left-6 -bottom-6 w-20 h-20 bg-gradient-to-tr from-skyblue to-white rounded-full blur-xl group-hover:scale-150 transition-transform duration-500 z-0"></div>
                                    
                                    <div class="relative z-10">
                                        <div class="flex items-center justify-between mb-6">
                                            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo to-royalblue text-white shadow-lg shadow-indigo/30 flex items-center justify-center transform group-hover:rotate-3 transition-transform duration-300">
                                                <i class="fa-solid fa-users text-xl"></i>
                                            </div>
                                            <div class="bg-skyblue text-indigo text-[10px] uppercase tracking-wider font-extrabold px-3 py-1 rounded-full border border-gray-200 group-hover:bg-gray-100 transition-colors">
                                                Dashboard
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <h3 class="font-black text-gray-900 text-2xl tracking-tight"><?php echo htmlspecialchars($c); ?></h3>
                                            <p class="text-xs text-gray-500 mt-1 font-medium">Manage class operations</p>
                                        </div>
                                    </div>
                                    
                                    <div class="relative z-10 pt-4 border-t border-gray-100/80 flex items-center justify-between text-indigo font-bold group-hover:text-royalblue transition-colors">
                                        <span class="text-sm">Open</span>
                                        <div class="w-8 h-8 rounded-full bg-skyblue flex items-center justify-center group-hover:bg-gray-200 transition-colors">
                                            <i class="fa-solid fa-arrow-right text-xs"></i>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function adminDonationAction(id, action) {
            const formData = new FormData();
            formData.append('id', id);
            formData.append('action', action);
            fetch('api_admin_donation_action.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.message || 'Action failed');
                }
            })
            .catch(() => alert('Action failed'));
        }

        const overviewReportData = {
            totalCollection: <?php echo json_encode(number_format($total_collection, 2)); ?>,
            totalStudents: <?php echo json_encode(number_format($total_students)); ?>,
            todayEntry: <?php echo json_encode(number_format($today_entry, 2)); ?>,
            topClass: <?php echo json_encode($top_class); ?>,
            recentActivity: <?php echo json_encode($recent_activity_for_pdf); ?>
        };

        function downloadOverviewPdf() {
            if (!window.jspdf || !window.jspdf.jsPDF) {
                alert('PDF library is still loading. Please try again.');
                return;
            }

            const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
            const doc = new jsPDF({ orientation: 'landscape' });
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(18);
            doc.text('AL MAHABAH Dashboard Report', 14, 18);

            doc.setFont('helvetica', 'normal');
            doc.setFontSize(11);
            doc.text(`Generated: ${new Date().toLocaleString()}`, 14, 27);

            doc.autoTable({
                startY: 38,
                theme: 'grid',
                head: [['Metric', 'Value']],
                body: [
                    ['Total Collection', `Rs. ${overviewReportData.totalCollection}`],
                    ['Total Students', overviewReportData.totalStudents],
                    ["Today's Entry", `Rs. ${overviewReportData.todayEntry}`],
                    ['Top Class', overviewReportData.topClass || '-']
                ],
                styles: { fontSize: 10 },
                headStyles: { fillColor: [76, 29, 149] }
            });

            const activityRows = overviewReportData.recentActivity.map(item => [
                item.donor_name || '',
                `Rs. ${Number(item.amount || 0).toFixed(2)}`,
                `${item.receiver_name || ''} (${item.class_name || ''})`,
                item.created_at || ''
            ]);

            doc.autoTable({
                startY: doc.lastAutoTable.finalY + 12,
                theme: 'grid',
                head: [['Donor', 'Amount', 'Receiver', 'Date']],
                body: activityRows.length ? activityRows : [['No recent activity', '', '', '']],
                styles: {
                    fontSize: 8.5,
                    cellPadding: 4,
                    valign: 'middle',
                    overflow: 'linebreak',
                    lineColor: [226, 232, 240],
                    lineWidth: 0.5
                },
                headStyles: {
                    fillColor: [30, 41, 59],
                    textColor: [255, 255, 255],
                    fontSize: 9.5,
                    fontStyle: 'bold',
                    halign: 'center'
                },
                columnStyles: {
                    1: { halign: 'right' },
                    3: { halign: 'center' }
                },
                alternateRowStyles: {
                    fillColor: [248, 250, 252]
                }
            });

            doc.save('AL_MAHABAH_Dashboard_Report.pdf');
        }

        // Chart.js implementation
        document.addEventListener('DOMContentLoaded', function() {
            const canvas = document.getElementById('collectionChart');
            if (canvas) {
                const ctx = canvas.getContext('2d');
                const collectionChart = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: <?php echo $chart_labels_json; ?>,
                        datasets: [
                            {
                                label: 'Received',
                                data: <?php echo $chart_received_json; ?>,
                                backgroundColor: '#20c997',
                                stack: 'Stack 0',
                                maxBarThickness: 24,
                                borderRadius: {
                                    topLeft: 2,
                                    topRight: 2,
                                    bottomLeft: 0,
                                    bottomRight: 0
                                }
                            },
                            {
                                label: 'Pending',
                                data: <?php echo $chart_pending_json; ?>,
                                backgroundColor: '#ffc107',
                                stack: 'Stack 0',
                                maxBarThickness: 24,
                                borderRadius: {
                                    topLeft: 2,
                                    topRight: 2,
                                    bottomLeft: 0,
                                    bottomRight: 0
                                }
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                mode: 'index',
                                intersect: false
                            }
                        },
                        scales: {
                            y: {
                                stacked: true,
                                beginAtZero: true,
                                border: { display: false },
                                grid: {
                                    color: 'rgba(0, 0, 0, 0.04)',
                                    drawBorder: false
                                },
                                ticks: {
                                    callback: function(value) {
                                        return '\u20b9' + (value >= 1000 ? (value/1000) + 'k' : value);
                                    },
                                    padding: 10,
                                    color: '#6b7280'
                                }
                            },
                            x: {
                                stacked: true,
                                border: { display: false },
                                grid: {
                                    display: false,
                                    drawBorder: false
                                },
                                ticks: {
                                    color: '#6b7280',
                                    padding: 10
                                }
                            }
                        }
                    }
                });

                // Live updates for chart
                setInterval(async () => {
                    try {
                        const response = await fetch('api_admin_chart_data.php');
                        if (response.ok) {
                            const data = await response.json();
                            collectionChart.data.labels = data.labels;
                            collectionChart.data.datasets[0].data = data.received;
                            collectionChart.data.datasets[1].data = data.pending;
                            collectionChart.update('none'); // Update without animation
                        }
                    } catch (error) {
                        console.error('Error fetching live chart data:', error);
                    }
                }, 10000); // Update every 10 seconds
            }
        });
        function verifyTabAdmin() {
            return {
                stats: <?php 
                    $json = json_encode($admin_verify_stats);
                    if (!$json) {
                        $safe = array();
                        foreach($admin_verify_stats as $k => $v) {
                            $safe[@iconv('UTF-8', 'UTF-8//IGNORE', $k) ?: $k] = $v;
                        }
                        $json = json_encode($safe);
                    }
                    echo $json ? $json : '{"All Classes":{"collected":0,"verified":0,"handed":0}}';
                ?>,
                get current() {
                    return this.stats[this.selectedClass] || {collected: 0, verified: 0, handed: 0};
                },
                searchQuery: '',
                selectedClass: 'All Classes',
                viewModalOpen: false,
                receiptData: {},
                viewReceipt(data) {
                    this.receiptData = data;
                    this.viewModalOpen = true;
                },
                verifySingleReceipt(donationId, action, event) {
                    if(!confirm('Are you sure you want to ' + action + ' this receipt?')) return;
                    
                    const btn = event.currentTarget;
                    const originalText = btn.innerHTML;
                    btn.innerHTML = `<i class='fa-solid fa-spinner fa-spin'></i>`;
                    btn.disabled = true;

                    const fd = new FormData();
                    fd.append('donation_id', donationId);
                    fd.append('action', action);
                    fetch('api_verify_collection.php', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(d => {
                            if(d.success) { 
                                if (action === 'verify') {
                                    const div = document.createElement('div');
                                    div.className = 'flex items-center gap-2';
                                    div.innerHTML = `
                                        <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                        <button onclick="document.dispatchEvent(new CustomEvent('unverify-receipt-admin', {detail: {id: ${donationId}, btn: this}}))" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
                                    `;
                                    btn.parentNode.replaceChild(div, btn);
                                } else {
                                    location.reload();
                                }
                            }
                            else {
                                alert('Error: ' + d.message);
                                btn.innerHTML = originalText;
                                btn.disabled = false;
                            }
                        })
                        .catch(() => {
                            alert('Verification failed');
                            btn.innerHTML = originalText;
                            btn.disabled = false;
                        });
                },
                deleteDonation(donationId, event) {
                    if(!confirm('Are you sure you want to permanently delete this donation? This action cannot be undone.')) return;
                    
                    const btn = event.currentTarget;
                    const originalText = btn.innerHTML;
                    btn.innerHTML = `<i class='fa-solid fa-spinner fa-spin'></i>`;
                    btn.disabled = true;

                    fetch('api_delete_donation.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ donation_id: donationId })
                    })
                    .then(r => r.json())
                    .then(d => {
                        if(d.success) {
                            location.reload();
                        } else {
                            alert('Error: ' + d.message);
                            btn.innerHTML = originalText;
                            btn.disabled = false;
                        }
                    })
                    .catch(() => {
                        alert('Deletion failed');
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    });
                }
            }
        }
        
        document.addEventListener('unverify-receipt-admin', function(e) {
            if(!confirm('Are you sure you want to unverify this receipt?')) return;
            const donationId = e.detail.id;
            const btn = e.detail.btn;
            const originalText = btn.innerHTML;
            btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i>`;
            btn.disabled = true;
            
            const fd = new FormData();
            fd.append('donation_id', donationId);
            fd.append('action', 'unverify');
            fetch('api_verify_collection.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if(d.success) location.reload();
                    else { alert('Error: ' + d.message); btn.innerHTML = originalText; btn.disabled = false; }
                })
                .catch(() => { alert('Failed'); btn.innerHTML = originalText; btn.disabled = false; });
        });
    </script>
    <script>
        const receiptTemplateUrl = "assets/images/receipt_template.jpg?v=<?php echo time(); ?>";
        const receiptTextSettings = <?php echo json_encode($receipt_settings); ?>;
    </script>
    <!-- jsPDF and receipt logic -->
    <script src="assets/js/receipt_generator.js?v=<?php echo time(); ?>"></script>
</body>
</html>



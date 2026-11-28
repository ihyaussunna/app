<?php
if (!defined('JSON_INVALID_UTF8_SUBSTITUTE')) { define('JSON_INVALID_UTF8_SUBSTITUTE', 0); }
require_once 'config.php';
if (!function_exists('js_str')) {
    function js_str($val) {
        $json = json_encode((string)$val, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$json) {
            $json = json_encode(@iconv("UTF-8", "UTF-8//IGNORE", (string)$val));
        }
        return $json ?: '""';
    }
}

$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// If admin visits with a class in URL, auto-login to that class
if ($is_admin && !empty($_GET['class'])) {
    $_SESSION['leader_logged_in'] = true;
    $_SESSION['leader_class'] = $_GET['class'];
}

if (!isset($_SESSION['leader_logged_in']) || $_SESSION['leader_logged_in'] !== true) {
    header('Location: leader-login.php');
    exit;
}

$leader_class = $_SESSION['leader_class'];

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

$include_not_received = isset($_GET['include_not_received']) && $_GET['include_not_received'] == '1';
$without_one_time = isset($_GET['without_one_time']) && $_GET['without_one_time'] == '1';
$onetime_condition = $without_one_time ? " AND (d.donation_month != 'One Time Payment' OR d.donation_month IS NULL)" : "";

// Combined query: fetch all receivers and their collection stats in a single database roundtrip
$receivers_stmt = $conn->prepare("
    SELECT r.id, r.name, r.reg_number, r.phone, r.hn_number,
           COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') $onetime_condition THEN d.amount ELSE 0 END), 0) as collected,
           COUNT(CASE WHEN d.id IS NOT NULL $onetime_condition THEN d.id ELSE NULL END) as donors
    FROM receivers r 
    LEFT JOIN donations d ON r.id = d.receiver_id 
    WHERE r.class_name = ? 
    GROUP BY r.id 
    ORDER BY LENGTH(r.hn_number) ASC, r.hn_number ASC, r.name ASC
");
$receivers_stmt->bind_param("s", $leader_class);
$receivers_stmt->execute();
$receivers_result = $receivers_stmt->get_result();

$all_receivers = [];
$started_receivers = [];
$not_started_receivers = [];
$total_collected = 0;
$total_donors = 0;

while($r = $receivers_result->fetch_assoc()) {
    $all_receivers[] = $r;
    if ($r['donors'] > 0) {
        $started_receivers[] = $r;
        $total_collected += (float)$r['collected'];
        $total_donors += (int)$r['donors'];
    } else {
        $not_started_receivers[] = $r;
    }
}
$receivers_stmt->close();

$total_receivers = count($all_receivers);
$target_donors = $total_receivers * 2;
$achieved_percent = $target_donors > 0 ? min(100, round(($total_donors / $target_donors) * 100, 1)) : 0;
$max_target_donors = $total_receivers * 5;
$max_achieved_percent = $max_target_donors > 0 ? min(100, round(($total_donors / $max_target_donors) * 100, 1)) : 0;

// Dynamic class rank with 60s cache
$all_class_ranks = function_exists('mahabha_cache_get') ? mahabha_cache_get('class_rankings_all') : null;
if ($all_class_ranks === null) {
    $all_class_ranks = [];
    $rank_q = $conn->query("
        SELECT r.class_name
        FROM receivers r 
        LEFT JOIN donations d ON r.id = d.receiver_id
        GROUP BY r.class_name
        ORDER BY (COUNT(d.id) / (COUNT(DISTINCT r.id) * 2)) DESC, COALESCE(SUM(d.amount), 0) DESC, r.class_name
    ");
    if ($rank_q) {
        $r_index = 1;
        while ($rrow = $rank_q->fetch_assoc()) {
            $all_class_ranks[$rrow['class_name']] = $r_index++;
        }
    }
    if (function_exists('mahabha_cache_set')) {
        mahabha_cache_set('class_rankings_all', $all_class_ranks, 60);
    }
}
$my_class_rank = $all_class_ranks[$leader_class] ?? 1;

// Top ranking receivers in the class
$top_receivers = $started_receivers;
usort($top_receivers, function($a, $b) {
    return $b['collected'] <=> $a['collected'];
});
$top_receivers = array_slice($top_receivers, 0, 5);

$all_receivers_data = [];
foreach($started_receivers as $r) {
    $r['status'] = 'Started';
    $all_receivers_data[] = $r;
}
foreach($not_started_receivers as $r) {
    $r['collected'] = 0;
    $r['donors'] = 0;
    $r['status'] = 'Not Started';
    $all_receivers_data[] = $r;
}

usort($all_receivers_data, function($a, $b) {
    $hnA = intval($a['hn_number']);
    $hnB = intval($b['hn_number']);
    if ($hnA == $hnB) {
        return strcmp($a['name'], $b['name']);
    }
    return ($hnA < $hnB) ? -1 : 1;
});

// Daily stats
$daily_stats_query = $conn->prepare("
    SELECT DATE(d.created_at) as date, 
           SUM(CASE WHEN d.status = 'Received' THEN d.amount ELSE 0 END) as received,
           SUM(CASE WHEN d.status = 'Pending' THEN d.amount ELSE 0 END) as pending
    FROM donations d
    JOIN receivers r ON d.receiver_id = r.id
    WHERE r.class_name = ? AND d.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(d.created_at)
    ORDER BY date ASC
");
$daily_stats_query->bind_param("s", $leader_class);
$daily_stats_query->execute();
$daily_stats_res = $daily_stats_query->get_result();
$daily_stats = [];
while($row = $daily_stats_res->fetch_assoc()) {
    $daily_stats[] = $row;
}

// Donor stats for class
$donors_stats_query = $conn->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN d.status = 'Received' THEN 1 ELSE 0 END) as received,
        SUM(CASE WHEN d.status = 'Pending' THEN 1 ELSE 0 END) as pending
    FROM donations d
    JOIN receivers r ON d.receiver_id = r.id
    WHERE r.class_name = ?
");
$donors_stats_query->bind_param("s", $leader_class);
$donors_stats_query->execute();
$donors_stats = $donors_stats_query->get_result()->fetch_assoc();
$class_total_donors = $donors_stats['total'] ?? 0;
$class_received_donors = $donors_stats['received'] ?? 0;
$class_pending_donors = $donors_stats['pending'] ?? 0;

// Today's Top 5 Classes
$today_top_classes_query = $conn->query("
    SELECT r.class_name, SUM(d.amount) as collected 
    FROM receivers r 
    JOIN donations d ON r.id = d.receiver_id 
    WHERE d.status = 'Received' AND d.created_at >= CURDATE() AND d.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    GROUP BY r.class_name 
    ORDER BY collected DESC 
    LIMIT 5
");
$today_top_classes = [];
if($today_top_classes_query) {
    while($row = $today_top_classes_query->fetch_assoc()) {
        $today_top_classes[] = $row;
    }
}

?>
<?php
$default_tab = isset($_GET['tab']) ? htmlspecialchars($_GET['tab']) : 'overview';
?>
<!DOCTYPE html>
<html lang="en" x-data="{ sidebarOpen: false, currentTab: localStorage.getItem('classCurrentTab_<?php echo htmlspecialchars($leader_class); ?>') || '<?php echo $default_tab; ?>' }" x-init="$watch('currentTab', val => localStorage.setItem('classCurrentTab_<?php echo htmlspecialchars($leader_class); ?>', val))">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Leader Dashboard | AL MAHABAH</title>
    <script>
    window.addEventListener('error', function(e) {
        let err = {
            message: e.message,
            filename: e.filename,
            lineno: e.lineno,
            colno: e.colno,
            stack: e.error ? e.error.stack : ''
        };
        let fd = new FormData();
        fd.append('log_error', JSON.stringify(err));
        fetch('api_log_error.php', { method: 'POST', body: fd });
    });
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
                        display: ['Space Grotesk', 'sans-serif'],
                        heading: ['Space Grotesk', 'sans-serif'],
                        body: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        magenta: '#1b6fa8',
                        crimson: '#1778b0',
                        coral: '#5cc3eb',
                        apricot: '#FBA85B',
                        peach: '#FDD884',
                        cream: '#f0f9ff',
                        lime: '#D7F395',
                        sage: '#A2DE9F',
                        mint: '#2ba9e0',
                        sky: '#2fa8df',
                        indigo: {
                            DEFAULT: '#0f4c81',
                            50: '#eef2ff',
                            100: '#e0e7ff',
                            200: '#c7d2fe',
                            300: '#a5b4fc',
                            400: '#818cf8',
                            500: '#6366f1',
                            600: '#4f46e5',
                            700: '#4338ca',
                            800: '#3730a3',
                            900: '#312e81',
                            950: '#0f4c81',
                        },
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
<script>
    if (window.jspdf && window.jspdf.jsPDF) {
        window.jsPDF = window.jspdf.jsPDF;
    }
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js" crossorigin="anonymous"></script>
    <style>
    <?php foreach ($uploaded_fonts as $font): ?>
    @font-face {
        font-family: '<?php echo htmlspecialchars($font['font_family']); ?>';
        font-weight: <?php echo htmlspecialchars($font['font_weight']); ?>;
        src: url('<?php echo htmlspecialchars($font['file_path']); ?>');
        font-display: swap;
    }
    <?php endforeach; ?>
    [x-cloak] { display: none !important; }
    /* Premium UI Enhancements */
    body { background-color: #f8fafc; }
    .glass-card {
        background: rgba(255, 255, 255, 0.9);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 1px solid rgba(255, 255, 255, 0.5);
    }
    .hover-float {
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .hover-float:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 24px -8px rgba(15, 76, 129, 0.15);
    }
    .bg-gradient-primary {
        background: linear-gradient(135deg, #1b6fa8 0%, #2ba9e0 100%);
    }
    .animate-pulse-subtle {
        animation: pulse-subtle 3s cubic-bezier(0.4, 0, 0.6, 1) infinite;
    }
    @keyframes pulse-subtle {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.95; box-shadow: 0 4px 12px rgba(43, 169, 224, 0.1); }
    }
    /* Critical Month Selection Modal Styles */
    .month-btn {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 0.75rem !important;
        padding: 0.5rem 0.25rem !important;
        font-size: 0.75rem !important;
        font-weight: 700 !important;
        cursor: pointer !important;
        border: 1px solid #d1d5db !important;
        background-color: #ffffff !important;
        color: #1e293b !important;
        min-height: 48px !important;
        box-sizing: border-box !important;
    }
    .month-btn span {
        display: block !important;
    }
    .month-btn.is-selected, button.month-btn.is-selected {
        background-color: #2563eb !important;
        background: #2563eb !important;
        border-color: #1d4ed8 !important;
        color: #ffffff !important;
        box-shadow: 0 4px 14px -1px rgba(37, 99, 235, 0.45) !important;
        transform: scale(1.05) !important;
        font-weight: 800 !important;
    }
    .month-btn.is-selected span, button.month-btn.is-selected span {
        color: #ffffff !important;
    }
    .month-btn.is-paid {
        background-color: #f1f5f9 !important;
        border-color: #cbd5e1 !important;
        color: #64748b !important;
        cursor: not-allowed !important;
        opacity: 0.9 !important;
    }
    .month-btn.is-paid span {
        color: #64748b !important;
    }
    </style>
    <link rel="stylesheet" href="styles.css?v=<?php echo file_exists(__DIR__ . '/styles.css') ? filemtime(__DIR__ . '/styles.css') : '2.5'; ?>">
    <link rel="icon" type="image/png" href="favicon.png">
    <!-- html2pdf -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
</head>
<body class="bg-gray-50 antialiased font-sans flex h-screen overflow-hidden">


    <!-- Sidebar -->
    <div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'" class="fixed inset-y-0 left-0 z-50 w-64 overflow-y-auto transition duration-300 transform bg-indigo lg:translate-x-0 lg:static lg:inset-0 text-white shadow-2xl flex flex-col border-r border-indigo-800/30">
        <div class="flex items-center justify-center py-6 border-b border-indigo-800/20">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-lg overflow-hidden border border-indigo-800/10 p-1">
                    <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                </div>
                <div class="flex flex-col">
                    <span class="text-2xl font-extrabold tracking-wider bg-gradient-to-r from-cream via-peach to-apricot bg-clip-text text-transparent flex items-center gap-2">
                        MAHABAH
                    </span>
                    <span class="text-[8px] font-bold text-indigo-200 tracking-widest mt-0.5 uppercase">Connecting Hearts Spreading Smiles</span>
                </div>
            </div>
        </div>

        <div class="mt-6 px-6 text-center">
            <div class="relative inline-block">
                <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($leader_class); ?>+Leader&background=FBA85B&color=fff" class="w-16 h-16 rounded-full mx-auto border-3 border-indigo-400/50 shadow-xl transition-transform duration-300 hover:scale-105">
            </div>
            <h3 class="font-bold text-md text-cream mt-2"><?php echo htmlspecialchars($leader_class); ?></h3>
            <p class="text-indigo-200 text-xs">Class Leader</p>
        </div>

        <nav class="mt-8 px-4 flex-grow space-y-1.5">
            <a @click="currentTab = 'overview'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'overview', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'overview'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-chart-pie w-6 text-lg" :class="currentTab === 'overview' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">Analytics</span>
            </a>
            <a @click="currentTab = 'receivers'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'receivers', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'receivers'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-users w-6 text-lg" :class="currentTab === 'receivers' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">Campaigners</span>
            </a>
            <a @click="currentTab = 'class_stats'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'class_stats', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'class_stats'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-ranking-star w-6 text-lg" :class="currentTab === 'class_stats' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">Class Rankings</span>
            </a>
            <a @click="currentTab = 'verify'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'verify', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'verify'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-check-double w-6 text-lg" :class="currentTab === 'verify' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">Verify Physical</span>
            </a>
            <a @click="currentTab = 'donors'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'donors', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'donors'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-address-book w-6 text-lg" :class="currentTab === 'donors' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">Donors Directory</span>
            </a>
            <a @click="currentTab = 'my_receipts'; sidebarOpen = false" 
               :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'my_receipts', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'my_receipts'}" 
               class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                <i class="fa-solid fa-receipt w-6 text-lg" :class="currentTab === 'my_receipts' ? 'text-coral' : 'text-indigo-200'"></i>
                <span class="mx-2 text-sm">My Receipts</span>
            </a>
        </nav>

        <div class="p-4 border-t border-indigo-800/30 bg-indigo-950/20">
            <?php if($is_admin): ?>
            <a href="leader-login.php" class="flex items-center px-4 py-2 mt-1 rounded-lg text-sm text-indigo-300 hover:text-white hover:bg-blue-500/10 transition-all">
                <i class="fa-solid fa-right-left w-6 text-md text-sky"></i>
                <span class="mx-2 font-bold">Switch Class</span>
            </a>
            <?php else: ?>
            <a href="index.php" class="flex items-center px-4 py-2 mt-1 rounded-lg text-sm text-indigo-300 hover:text-white hover:bg-red-500/10 transition-all">
                <i class="fa-solid fa-right-from-bracket w-6 text-md text-crimson"></i>
                <span class="mx-2">Logout</span>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Main Content Page Wrapper -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto bg-gray-50">
        
        <header class="bg-white border-b border-gray-200/80 px-4 sm:px-6 py-3 sm:py-4 flex justify-between items-center sticky top-0 z-40">
            <div class="flex items-center gap-3 sm:gap-4 flex-1 min-w-0">
                <button @click="sidebarOpen = true" class="text-gray-500 hover:text-gray-700 focus:outline-none lg:hidden shrink-0">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-lg sm:text-xl font-extrabold text-gray-950 tracking-tight truncate" x-text="currentTab === 'overview' ? 'Class Analytics' : (currentTab === 'class_stats' ? 'Class Rankings' : (currentTab === 'verify' ? 'Verify Physical Collections' : (currentTab === 'donors' ? 'Donors Directory' : (currentTab === 'my_receipts' ? 'My Receipts' : 'Campaigner Statistics'))))"></h1>
            </div>
            <div class="flex items-center gap-2 sm:gap-3 px-2 sm:px-3 py-1 sm:py-1.5 rounded-full bg-gray-50 border border-gray-150 shrink-0">
                <div class="w-6 h-6 sm:w-8 sm:h-8 rounded-full bg-indigo/10 text-indigo font-bold text-xs sm:text-sm flex items-center justify-center">L</div>
                <span class="text-xs sm:text-sm font-semibold text-gray-700 hidden sm:inline-block">Leader</span>
            </div>
        </header>

        <main class="p-4 sm:p-6 sm:p-8 flex-grow min-w-0 overflow-x-hidden">
            
            <div x-show="currentTab === 'overview'" x-transition>
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 sm:mb-8 gap-2">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900">Class Progress</h2>
                        <p class="text-sm text-gray-500 mt-1">Analytics for <?php echo htmlspecialchars($leader_class); ?></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6 mb-6 sm:mb-8">
                    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-gray-200/60 shadow-sm backdrop-blur-sm">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-10 h-10 bg-indigo text-white rounded-xl flex items-center justify-center shadow-md">
                                <i class="fa-solid fa-ranking-star text-lg"></i>
                            </div>
                        </div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Class Rank</p>
                        <h3 class="text-2xl font-black text-gray-950">#<?php echo $my_class_rank; ?></h3>
                    </div>
                    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-gray-200/60 shadow-sm backdrop-blur-sm">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-10 h-10 bg-mint text-white rounded-xl flex items-center justify-center shadow-md">
                                <i class="fa-solid fa-bullseye text-lg"></i>
                            </div>
                        </div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Target Donors</p>
                        <h3 class="text-2xl font-black text-gray-950"><?php echo $target_donors; ?></h3>
                    </div>
                    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-gray-200/60 shadow-sm backdrop-blur-sm">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-10 h-10 bg-sky text-white rounded-xl flex items-center justify-center shadow-md">
                                <i class="fa-solid fa-user-check text-lg"></i>
                            </div>
                        </div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Donors</p>
                        <h3 class="text-2xl font-black text-gray-950"><?php echo $total_donors; ?></h3>
                    </div>
                    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-gray-200/60 shadow-sm backdrop-blur-sm">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-10 h-10 bg-apricot text-white rounded-xl flex items-center justify-center shadow-md">
                                <i class="fa-solid fa-chart-line text-lg"></i>
                            </div>
                        </div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Achieved %</p>
                        <h3 class="text-2xl font-black text-gray-950"><?php echo $achieved_percent; ?>%</h3>
                    </div>
                    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-gray-200/60 shadow-sm backdrop-blur-sm">
                        <div class="flex items-center justify-between mb-4">
                            <div class="w-10 h-10 bg-crimson text-white rounded-xl flex items-center justify-center shadow-md">
                                <i class="fa-solid fa-indian-rupee-sign text-lg"></i>
                            </div>
                        </div>
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Collected</p>
                        <h3 class="text-2xl font-black text-gray-950">&#8377; <?php echo number_format($total_collected, 2); ?></h3>
                    </div>
                </div>

                <!-- Donors Stats Section -->
                <div class="bg-gradient-to-r from-teal-500 to-emerald-600 rounded-2xl p-4 sm:p-6 text-white mb-6 sm:mb-8 shadow-lg relative overflow-hidden">
                    <div class="absolute -right-10 -top-10 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
                    <div class="relative z-10 flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                        <div>
                            <h3 class="text-sm font-bold uppercase tracking-wider text-emerald-100 mb-1">Total Donors Overview</h3>
                            <h2 class="text-3xl sm:text-4xl font-black"><?php echo number_format($class_total_donors); ?> <span class="text-lg font-medium">Donors</span></h2>
                        </div>
                        <div class="flex gap-6 sm:text-right">
                            <div>
                                <p class="text-xs text-emerald-100 uppercase tracking-widest font-bold">Received (Paid)</p>
                                <p class="text-xl font-bold text-white"><?php echo number_format($class_received_donors); ?></p>
                            </div>
                            <div>
                                <p class="text-xs text-emerald-100 uppercase tracking-widest font-bold">Pending (Not Paid)</p>
                                <p class="text-xl font-bold text-yellow-300"><?php echo number_format($class_pending_donors); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Progress Bar -->
                <div class="bg-white rounded-2xl p-4 sm:p-6 shadow-sm border border-gray-150 mb-6 sm:mb-8">
                    <h3 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                        Target Completion Progress
                        <?php if($achieved_percent >= 100): ?>
                            <span class="inline-flex items-center gap-1 bg-yellow-100 text-yellow-800 text-[10px] px-2 py-0.5 rounded-full font-bold border border-yellow-200" title="Minimum Target Achieved">
                                <i class="fa-solid fa-medal"></i> Min Target
                            </span>
                        <?php endif; ?>
                    </h3>
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-sm font-bold text-gray-700"><?php echo $total_donors; ?> Donors</span>
                        <span class="text-sm font-bold text-gray-700">Min Target: <?php echo $target_donors; ?> Donors</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-4 mb-4">
                        <div class="bg-gradient-to-r from-mint to-sky h-4 rounded-full transition-all duration-1000" style="width: <?php echo $achieved_percent; ?>%"></div>
                    </div>
                    
                    <!-- Max Target Progress -->
                    <div class="flex items-center justify-between mb-2 mt-4">
                        <span class="text-xs font-bold text-gray-500">Max Target Progress</span>
                        <span class="text-xs font-bold text-gray-500">Max Target: <?php echo $max_target_donors; ?> Donors</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 border border-gray-200">
                        <div class="bg-indigo h-2.5 rounded-full transition-all duration-1000" style="width: <?php echo $max_achieved_percent; ?>%"></div>
                    </div>
                </div>

                <!-- Daily Collection Chart Area -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-150 p-4 sm:p-6 mb-6 sm:mb-8">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-gray-950">Daily Collection Detailed View</h3>
                        <div class="text-xs font-bold text-gray-500 px-3 py-1 bg-gray-100 rounded-lg">Last 30 Days</div>
                    </div>
                    <div class="relative h-72 w-full">
                        <canvas id="classDailyCollectionChart"></canvas>
                    </div>
                </div>

                <div class="grid lg:grid-cols-2 gap-6 mb-6 sm:mb-8">
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-150 p-4 sm:p-6">
                        <h3 class="text-lg font-bold text-gray-950 mb-6 flex items-center gap-2"><i class="fa-solid fa-trophy text-peach"></i> Top Campaigners</h3>
                        <div class="space-y-4">
                            <?php foreach($top_receivers as $i => $receiver): ?>
                            <div class="flex items-center justify-between p-3 rounded-xl bg-gray-50 border border-gray-100">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full bg-indigo text-white flex items-center justify-center font-bold text-sm">#<?php echo $i + 1; ?></div>
                                    <div>
                                        <p class="font-bold text-gray-900 text-sm"><?php echo htmlspecialchars($receiver['name']); ?></p>
                                        <p class="text-xs text-gray-500">HN: <?php echo htmlspecialchars($receiver['hn_number']); ?></p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-mint">&#8377;<?php echo number_format($receiver['collected'], 0); ?></p>
                                    <p class="text-[10px] text-gray-500"><?php echo $receiver['donors']; ?> Donors</p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if(empty($top_receivers)): ?>
                                <p class="text-gray-500 text-sm text-center py-4">No collections yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RECEIVERS TAB -->
            <div x-show="currentTab === 'receivers'" x-transition style="display: none;" x-data="receiversData()">
                <div class="flex flex-col md:flex-row justify-between items-start mb-6 gap-4">
                    <div class="w-full md:w-1/2 flex-1">
                        <h2 class="text-2xl md:text-3xl font-bold text-gray-900 leading-tight">Campaigners<br class="md:hidden"> List</h2>
                        <p class="text-xs sm:text-sm text-gray-500 mt-2 mb-3">See who has started collecting and who hasn't.</p>
                        
                        <form method="GET" class="flex flex-wrap gap-3 items-center">
                            <input type="hidden" name="tab" value="receivers">
                            <label class="flex items-center gap-2 cursor-pointer text-xs sm:text-sm font-semibold text-gray-700 bg-white px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors shadow-sm">
                                <input type="checkbox" name="include_not_received" value="1" class="rounded text-indigo focus:ring-indigo" onchange="this.form.submit()" <?php echo $include_not_received ? 'checked' : ''; ?>>
                                <span>Include Not Received</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer text-xs sm:text-sm font-semibold text-gray-700 bg-white px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors shadow-sm">
                                <input type="checkbox" name="without_one_time" value="1" class="rounded text-indigo focus:ring-indigo" onchange="this.form.submit()" <?php echo $without_one_time ? 'checked' : ''; ?>>
                                <span>Without One Time Payment</span>
                            </label>
                        </form>
                    </div>
                    <div class="w-full md:w-1/2 flex flex-col items-end gap-3 flex-1">
                        <select x-model="filter" class="w-full md:w-auto px-3 sm:px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-indigo/50">
                            <option value="all">All Campaigners</option>
                            <option value="started">Started Campaigners</option>
                            <option value="not_started">Not Started Campaigners</option>
                            <option value="target_completed">Target Completed (2+ Donors)</option>
                            <option value="not_target_completed">Not Target Completed (< 2 Donors)</option>
                        </select>
                        <div class="flex flex-col sm:flex-row gap-2 w-full justify-end">
                            <div x-data="{ showDownloadModal2: false }" class="relative w-full sm:w-auto">
                                <button @click="showDownloadModal2 = true" class="w-full justify-center bg-indigo text-white hover:bg-indigo-700 text-sm px-4 py-2 flex items-center gap-2 rounded-lg font-bold shadow-sm transition-colors">
                                    <i class="fa-solid fa-download"></i> <span class="hidden sm:inline">Download Report</span><span class="sm:hidden">Export</span>
                                </button>
                                <div x-show="showDownloadModal2" @click.away="showDownloadModal2 = false" class="absolute right-0 mt-2 w-64 bg-white rounded-lg shadow-xl border border-gray-100 p-4 z-50 text-left" style="display: none;">
                                    <h4 class="font-bold text-gray-900 mb-2">Select fields to copy/download:</h4>
                                    <div class="space-y-2 mb-4 text-sm">
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.hn" class="rounded text-royalblue"> HN Number</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.name" class="rounded text-royalblue"> Campaigner Name</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.phone" class="rounded text-royalblue"> Phone Number</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.status" class="rounded text-royalblue"> Status</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.donors" class="rounded text-royalblue"> Donors Count</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" x-model="copyColumns.collected" class="rounded text-royalblue"> Collected Amount</label>
                                    </div>
                                    <div class="flex flex-col gap-2">
                                        <div class="flex gap-2">
                                            <button @click="exportData('excel'); showDownloadModal2 = false" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-excel mr-1"></i> Excel</button>
                                            <button @click="exportData('pdf'); showDownloadModal2 = false" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1"><i class="fa-solid fa-file-pdf mr-1"></i> PDF</button>
                                        </div>
                                        <button @click="exportData('copy'); showDownloadModal2 = false" class="bg-gray-800 hover:bg-black text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-solid fa-table mr-1"></i> Copy as Table</button>
                                        <button @click="exportData('whatsapp'); showDownloadModal2 = false" class="bg-[#25D366] hover:bg-[#128C7E] text-white text-xs px-3 py-1.5 rounded w-full"><i class="fa-brands fa-whatsapp mr-1"></i> Copy for WhatsApp</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse whitespace-nowrap min-w-[500px]" id="receiversTable">
                            <thead>
                                <tr class="bg-gray-50 text-[10px] sm:text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold">Name</th>
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold">Reg. Number / Phone</th>
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold text-right sm:text-left">HN</th>
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold hidden sm:table-cell">Status</th>
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold hidden md:table-cell">Donors</th>
                                    <th class="py-3 px-3 sm:py-4 sm:px-6 font-bold hidden sm:table-cell">Collected Amount</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs sm:text-sm divide-y divide-gray-50">
                                <template x-for="r in filteredCampaigners" :key="r.id">
                                    <tr :class="r.status === 'Started' ? 'hover:bg-gray-50' : 'hover:bg-red-50/30'">
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 font-bold text-gray-900">
                                            <div x-text="r.name" class="break-words"></div>
                                            <!-- Mobile specific info -->
                                            <div class="sm:hidden mt-2 space-y-1.5 flex flex-col items-start">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span x-show="r.status === 'Started'" class="bg-emerald-100 text-emerald-700 text-[10px] font-bold px-1.5 py-0.5 rounded">Started</span>
                                                    <span x-show="r.status === 'Not Started'" class="bg-red-100 text-red-700 text-[10px] font-bold px-1.5 py-0.5 rounded">Not Started</span>
                                                    <span class="text-gray-500 font-medium text-[10px]" x-text="r.donors + ' Donors'"></span>
                                                </div>
                                                <div class="text-[11px] font-bold" :class="r.status === 'Started' ? 'text-mint' : 'text-gray-400'" x-text="r.status === 'Started' ? '&#8377;' + Number(r.collected).toFixed(2) : '&#8377;0.00'"></div>
                                            </div>
                                        </td>
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 align-top sm:align-middle">
                                            <div class="text-gray-900 font-medium" x-text="r.reg_number"></div>
                                            <template x-if="r.phone">
                                                <a :href="'tel:' + r.phone" class="text-[11px] sm:text-xs text-mint hover:text-sky flex items-center gap-1 mt-1 font-bold whitespace-nowrap">
                                                    <i class="fa-solid fa-phone"></i> <span x-text="r.phone"></span>
                                                </a>
                                            </template>
                                            <template x-if="!r.phone">
                                                <span class="text-[11px] sm:text-xs text-gray-400 mt-1 block">No Phone</span>
                                            </template>
                                        </td>
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 text-gray-600 text-right sm:text-left align-top sm:align-middle font-medium" x-text="r.hn_number"></td>
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 hidden sm:table-cell align-middle">
                                            <span x-show="r.status === 'Started'" class="bg-emerald-100 text-emerald-700 text-xs font-bold px-2 py-1 rounded">Started</span>
                                            <span x-show="r.status === 'Not Started'" class="bg-red-100 text-red-700 text-xs font-bold px-2 py-1 rounded">Not Started</span>
                                        </td>
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 hidden md:table-cell align-middle" :class="r.status === 'Started' ? 'text-gray-600' : 'text-gray-400'" x-text="r.donors"></td>
                                        <td class="py-3 px-3 sm:py-4 sm:px-6 font-bold hidden sm:table-cell align-middle" :class="r.status === 'Started' ? 'text-mint' : 'text-gray-400'" x-text="r.status === 'Started' ? '&#8377;' + Number(r.collected).toFixed(2) : '&#8377;0.00'"></td>
                                    </tr>
                                </template>
                                <tr x-show="filteredCampaigners.length === 0">
                                    <td colspan="5" class="py-8 text-center text-gray-500 font-semibold">No campaigners found for this filter.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- CLASS RANKINGS TAB -->
            <div x-show="currentTab === 'class_stats'" x-transition style="display: none;"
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
                            text += `&#8377;_${dateStr}  I â±ï¸${timeStr}_\n_______________________\n\n`;
                            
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
                                    LEFT JOIN donations d ON r.id = d.receiver_id $onetime_condition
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
                                        <div class="font-bold <?php echo $crow['class_name'] === $leader_class ? 'text-indigo' : 'text-gray-900'; ?> flex flex-wrap items-center gap-2">
                                            <?php echo htmlspecialchars($crow['class_name']); ?>
                                            <?php if($crow['class_name'] === $leader_class): ?>
                                                <span class="text-[10px] bg-indigo text-white px-2 py-0.5 rounded-full">You</span>
                                            <?php endif; ?>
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

            <!-- VERIFY PHYSICAL TAB -->
            <div x-show="currentTab === 'verify'" x-transition style="display: none;"
                 x-data="verifyTab()">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-900">Verify Physical Collections</h2>
                    <p class="text-sm text-gray-500 mt-1">Approve amounts received directly from your class campaigners' hands.</p>
                </div>

                <?php
                $class_total_collected = 0;
                $class_total_verified = 0;
                $class_total_handed_over = 0;

                $stats_q = $conn->query("
                    SELECT 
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
                        END) as total_verified
                    FROM receivers r
                    LEFT JOIN donations d ON r.id = d.receiver_id
                    WHERE r.class_name = '" . $conn->real_escape_string($leader_class) . "'
                ");
                if ($stats_q && $s = $stats_q->fetch_assoc()) {
                    $class_total_collected = (float)$s['total_collected'];
                    $class_total_verified = (float)$s['total_verified'];
                }

                $ho_q = $conn->query("SELECT amount_handed_over FROM class_leaders WHERE class_name = '" . $conn->real_escape_string($leader_class) . "'");
                if ($ho_q && $ho = $ho_q->fetch_assoc()) {
                    $class_total_handed_over = (float)$ho['amount_handed_over'];
                }
                ?>
                
                <div class="grid sm:grid-cols-3 gap-5 mb-6 sm:mb-8">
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
                                <span class="text-3xl font-black text-gray-900">&#8377;<?php echo number_format($class_total_collected); ?></span>
                            </div>
                            <div class="mt-2 text-xs font-medium text-gray-400 flex items-center gap-1">
                                <i class="fa-solid fa-circle-info"></i> Overall class collection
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
                                <span class="text-3xl font-black text-blue-900">&#8377;<?php echo number_format($class_total_verified); ?></span>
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
                                <span class="text-3xl font-black text-emerald-900">&#8377;<?php echo number_format($class_total_handed_over); ?></span>
                            </div>
                            <div class="mt-2 text-xs font-medium text-emerald-600/70 flex items-center gap-1">
                                <i class="fa-solid fa-shield-halved"></i> Amount handed to admin
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-6 flex justify-end">
                    <div class="relative w-full sm:w-80">
                        <i class="fa-solid fa-search absolute left-3 top-3 text-gray-400 text-sm"></i>
                        <input type="text" x-model="searchQuery" placeholder="Search campaigner by name or HN..." class="w-full pl-9 pr-4 py-2 text-sm border border-gray-200 rounded-lg outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all bg-white shadow-sm">
                    </div>
                </div>

                <div class="space-y-4">
                    <?php
                    // Batch-load all donations for this class to eliminate N+1 queries
                    $all_receipts_by_receiver = [];
                    $class_esc = $conn->real_escape_string($leader_class);
                    $all_receipts_res = $conn->query("
                        SELECT d.id, d.receiver_id, d.donor_name, d.donor_phone, d.donor_whatsapp, d.donor_address, 
                               d.amount, d.donation_month, d.donation_date, d.receipt_no, d.is_verified, d.verified_months, d.month_plan, d.status
                        FROM donations d
                        JOIN receivers r ON d.receiver_id = r.id
                        WHERE r.class_name = '$class_esc'
                        ORDER BY d.id DESC
                    ");
                    if ($all_receipts_res) {
                        while($r = $all_receipts_res->fetch_assoc()) {
                            $all_receipts_by_receiver[(int)$r['receiver_id']][] = $r;
                        }
                    }

                    $campaigners_q = $conn->query("
                        SELECT r.id, r.name, r.hn_number, r.phone,
                               COALESCE(SUM(d.amount), 0) AS total_collected,
                               COALESCE(SUM(CASE 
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
                               END), 0) AS total_verified_amount,
                               COUNT(d.id) AS total_donors,
                               SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) AS verified_donors
                        FROM receivers r
                        LEFT JOIN donations d ON r.id = d.receiver_id
                        WHERE r.class_name = '" . $conn->real_escape_string($leader_class) . "'
                        GROUP BY r.id
                        ORDER BY LENGTH(r.hn_number), r.hn_number
                    ");
                    if ($campaigners_q && $campaigners_q->num_rows > 0):
                        while($c = $campaigners_q->fetch_assoc()):
                            $percent = $c['total_donors'] > 0 ? ($c['verified_donors'] / $c['total_donors']) * 100 : 0;
                            // Transforming color red -> yellow -> green
                            $colorClass = $percent == 100 ? 'bg-green-500' : ($percent >= 50 ? 'bg-yellow-400' : 'bg-red-500');
                    ?>
                    <div x-show="searchQuery === '' || $el.dataset.searchname.includes(searchQuery.toLowerCase())" data-searchname="<?php echo strtolower(htmlspecialchars($c['name'].' '.$c['hn_number'])); ?>" x-data="{ expanded: false }" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                        <div @click="expanded = !expanded" class="p-4 flex flex-col sm:flex-row sm:items-center justify-between cursor-pointer hover:bg-gray-50 transition gap-4">
                            <div class="flex-1">
                                <h3 class="font-bold text-gray-900 text-lg flex items-center flex-wrap gap-2">
                                    <?php echo htmlspecialchars($c['name']); ?> 
                                    <span class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded font-bold">HN: <?php echo htmlspecialchars($c['hn_number']); ?></span>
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
                            $current_receipts = $all_receipts_by_receiver[(int)$c['id']] ?? [];
                            if (!empty($current_receipts)):
                                echo '<div class="space-y-3">';
                                foreach($current_receipts as $r):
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
                                        <span class="font-bold text-green-600">&#8377;<?php echo number_format($r['amount']); ?></span>
                                        <span class="bg-indigo-100 text-indigo-700 px-2 rounded font-bold"><?php echo htmlspecialchars($m_name); ?></span>
                                        <span>&bull;</span>
                                        <span><?php echo date('d M Y', strtotime($r['donation_date'])); ?></span>
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <button @click="viewReceipt(<?php echo htmlspecialchars(json_encode([
                                        'donor_name' => $r['donor_name'],
                                        'amount' => $r['amount'],
                                        'date' => $r['donation_date'],
                                        'receipt_no' => $r['receipt_no'],
                                        'month' => $r['donation_month'],
                                        'plan' => $r['month_plan'] ?? 'N/A',
                                        'status' => $r['status'] ?? 'Received'
                                    ])); ?>)" class="text-xs bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 px-3 py-1.5 rounded font-bold transition flex items-center justify-center gap-1"><i class="fa-solid fa-eye"></i> View</button>
                                    
                                    <?php if(!$is_verified_m): ?>
                                    <button @click.stop="if(confirm('Verify <?php echo $m_name; ?>?')){ let fd=new FormData(); fd.append('action','verify'); fd.append('donation_id', <?php echo $r['id']; ?>); fd.append('month', '<?php echo $m_name; ?>'); fetch('api_verify_receipt.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.location.reload(); else alert(res.message);}); }" class="text-xs bg-emerald-500 text-white hover:bg-emerald-600 px-4 py-1.5 rounded font-bold transition flex items-center justify-center shadow-sm">Verify</button>
                                    <?php else: ?>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                        <button @click.stop="if(confirm('Unverify <?php echo $m_name; ?>?')){ let fd=new FormData(); fd.append('action','verify'); fd.append('donation_id', <?php echo $r['id']; ?>); fd.append('month', '<?php echo $m_name; ?>'); fd.append('unverify', 1); fetch('api_verify_receipt.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{if(res.success) window.location.reload(); else alert(res.message);}); }" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php 
                                    endforeach;
                                endforeach;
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
                        <p class="text-gray-500 font-medium">No campaigners found in this class.</p>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Receipt Modal -->
                <div x-show="viewModalOpen" class="fixed inset-0 z-[100] bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="viewModalOpen = false">
                    <div class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-sm mx-auto overflow-hidden shadow-2xl relative border border-gray-100">
                        <div class="modal-header-gradient p-4 text-center text-white">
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
                            <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                <span class="text-xs font-bold text-gray-400 uppercase">Status</span>
                                <span class="font-bold text-sm px-2 py-0.5 rounded text-right" 
                                      :class="receiptData.status === 'Received' ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'" 
                                      x-text="receiptData.status"></span>
                            </div>
                            <button @click="viewModalOpen = false" class="w-full mt-4 bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 rounded-xl transition shadow-sm">Close Window</button>
                        </div>
                    </div>
                </div>
            </div>

                <!-- DONORS DIRECTORY TAB -->
                <div x-show="currentTab === 'donors'" x-transition style="display: none;"
                    @open-month-receipt.window="monthReceiptData = $event.detail; monthReceiptModalOpen = true; receiptImageUrl = ''; generateReceiptImage(monthReceiptData).then(url => receiptImageUrl = url).catch(e => { alert('Error generating receipt: ' + e.message); monthReceiptModalOpen = false; });"
                    @open-renew-modal.window="openRenewAdmin($event.detail.receiver_id, $event.detail.name, $event.detail.phone, $event.detail.whatsapp, $event.detail.plan, $event.detail.paidMonths)"
                    @refresh-donors.window="refreshDonors(true)"
                     x-data="{ 
                        loadingMore: false,
                        init() {
                            this.refreshDonors();
                        },
                        refreshDonors(isSilent = false) {
                            this.loadingMore = true;
                            let table = this.$refs.table;
                            if (table && !isSilent) {
                                table.querySelectorAll('tbody.donor-group, #table-spinner').forEach(el => el.remove());
                                table.insertAdjacentHTML('beforeend', '<tbody id=\'table-spinner\'><tr><td colspan=\'9\' class=\'py-12 text-center text-gray-400\'><i class=\'fa-solid fa-spinner fa-spin text-4xl mb-3 text-indigo-500\'></i><p class=\'mt-2 font-bold\'>Loading donors list...</p></td></tr></tbody>');
                            }
                            window.donorPaymentsClass = {};
                            window.donorLatestRowClass = {};
                            let fd = new FormData();
                            fd.append('class_name', '<?php echo addslashes($leader_class); ?>');
                            fetch('api_load_class_donors.php', { method: 'POST', body: fd })
                            .then(async r => {
                                const text = await r.text();
                                let data;
                                try {
                                    data = JSON.parse(text);
                                } catch (e) {
                                    throw new Error('Invalid JSON from api_load_class_donors.php: ' + text.slice(0, 200));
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
                                    } else if (!isSilent) {
                                        table.insertAdjacentHTML('beforeend', '<tbody id=\'table-spinner\'><tr><td colspan=\'9\' class=\'py-12 text-center text-gray-400\'><i class=\'fa-solid fa-inbox text-4xl mb-3 text-gray-200\'></i><p class=\'mt-2\'>No donors found for this class</p></td></tr></tbody>');
                                    }
                                }
                                window.donorPaymentsClass = Object.assign({}, data.payments || {});
                                window.donorLatestRowClass = Object.assign({}, data.latestRow || {});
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
                                console.error('Failed to load remaining donors', e);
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
                        searchQuery: '', 
                        shouldShowRow(dkey, status, plan, isVerified) {
                            const dkeyStr = dkey || '';
                            const statusStr = status || '';
                            const planStr = plan || '';
                            const isVerifiedBool = !!isVerified;

                            const isOneTime = planStr.includes('One Time') || planStr === '';
                            const payments = (window.donorPaymentsClass || {})[dkeyStr] || {};
                            const paidMonthsCount = Object.keys(payments).length;
                            const is10MonthCompleted = paidMonthsCount >= 10;

                            if (this.sortOrder === 'Without One Time' && isOneTime) return false;
                            if (this.sortOrder === 'Without 10 Month' && is10MonthCompleted) return false;
                            if (this.sortOrder === 'One Time & 10 Month' && !isOneTime && !is10MonthCompleted) return false;
                            if (this.sortOrder === 'Without One Time & 10 Month' && (isOneTime || is10MonthCompleted)) return false;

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
                            let table = this.$refs.table || document.querySelector('.donors-table');
                            let groups = Array.from(table.querySelectorAll('tbody.donor-group'));
                            if (this.sortOrder === 'High to Low') {
                                groups.sort((a, b) => parseFloat(b.dataset.donorAmount) - parseFloat(a.dataset.donorAmount));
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
                                         this.refreshDonors();
                                     } else {
                                        alert('Error: ' + res.message);
                                        btn.innerHTML = originalText;
                                        btn.disabled = false;
                                    }
                                });
                        },
                        renewModalOpen: false,
                        renewData: { receiver_id: '', name: '', phone: '', whatsapp: '', plan: '', amount: '', selectedMonths: [], paidMonths: [], perMonthRate: 100 },
                        openRenewAdmin(receiver_id, name, phone, whatsapp, plan, paidMonths) {
                            let rate = 100;
                            if(plan.includes('1000')) rate = 1000;
                            else if(plan.includes('500')) rate = 500;
                            else if(plan.includes('200')) rate = 200;
                            else if(plan.includes('100')) rate = 100;
                            
                            const paid = (paidMonths || '').split(',').map(m => m.trim()).filter(m => m !== '');
                            const allMonths = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'];
                            const available = allMonths.filter(m => !paid.includes(m));
                            const initialSelected = available.length > 0 ? [available[0]] : [];
                            
                            this.renewData = { 
                                receiver_id, name, phone, whatsapp, plan, 
                                perMonthRate: rate,
                                amount: rate * initialSelected.length,
                                selectedMonths: initialSelected, 
                                paidMonths: paid
                            };
                            this.renewModalOpen = true;
                        },
                        toggleRenewMonth(m) {
                            if (this.renewData.paidMonths.includes(m)) return;
                            if (this.renewData.selectedMonths.includes(m)) {
                                this.renewData.selectedMonths = this.renewData.selectedMonths.filter(x => x !== m);
                            } else {
                                this.renewData.selectedMonths.push(m);
                            }
                            this.renewData.amount = this.renewData.perMonthRate * this.renewData.selectedMonths.length;
                        },
                        saveRenew() {
                            if (this.renewData.selectedMonths.length === 0) {
                                alert('Please select at least one month');
                                return;
                            }
                            if (!this.renewData.amount || parseFloat(this.renewData.amount) <= 0) {
                                alert('Please enter a valid amount');
                                return;
                            }
                            const fd = new FormData();
                            fd.append('donor_name', this.renewData.name);
                            fd.append('donor_phone', this.renewData.phone);
                            fd.append('donor_whatsapp', this.renewData.whatsapp);
                            fd.append('month_plan', this.renewData.plan);
                            fd.append('amount', this.renewData.amount);
                            fd.append('donation_month', this.renewData.selectedMonths.join(', '));
                            fd.append('receiver_id', this.renewData.receiver_id);
                            
                            fetch('api_renew_donation.php', { method: 'POST', body: fd })
                            .then(r => r.text())
                            .then(text => {
                                let d;
                                try {
                                    d = JSON.parse(text);
                                } catch(err) {
                                    console.error('Invalid JSON response:', text);
                                    alert('Server Error: ' + text.substring(0, 150));
                                    return;
                                }
                                if (d.success) {
                                    this.renewModalOpen = false;
                                    this.monthReceiptData = d;
                                    this.monthReceiptModalOpen = true;
                                    this.receiptImageUrl = '';
                                    generateReceiptImage(d).then(url => this.receiptImageUrl = url).catch(e => { alert('Error generating receipt: ' + e.message); });
                                    window.dispatchEvent(new CustomEvent('refresh-donors'));
                                } else {
                                    alert('Error: ' + (d.message || 'Renewal failed'));
                                }
                            })
                            .catch(err => {
                                alert('Request failed: ' + (err.message || err));
                            });
                        },
                        exportData(type) {
                            let groups = Array.from(document.querySelectorAll('.donors-table tbody.donor-group'));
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
                                    if (row && row.children.length > 1) {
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
                                let ws = XLSX.utils.aoa_to_sheet(data);
                                let wb = XLSX.utils.book_new();
                                XLSX.utils.book_append_sheet(wb, ws, 'Donors Directory');
                                XLSX.writeFile(wb, 'Class_Donors_Directory.xlsx');
                            } else if(type === 'pdf') {
                                const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                                const doc = new jsPDF({ orientation: 'landscape' });
                                doc.text('Class Donors Directory', 14, 15);
                                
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
                                doc.save('Class_Donors_Directory.pdf');
                            } else if(type === 'copy') {
                                let text = data.map(row => row.join('\t')).join('\n');
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Table data copied to clipboard!');
                                }).catch(err => {
                                    alert('Failed to copy data.');
                                });
                            } else if(type === 'whatsapp') {
                                let text = '*Donors Directory*\n\n';
                                let bodyLines = data.slice(1).map(row => {
                                    return row.map((val, i) => `*${headers[i]}:* ${val}`).join('\n');
                                });
                                text += bodyLines.join('\n\n-----------------\n\n');
                                navigator.clipboard.writeText(text).then(() => {
                                    alert('Data copied for WhatsApp!');
                                }).catch(err => {
                                    alert('Failed to copy data.');
                                });
                            }
                        }
                     }">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">Donors Directory</h2>
                            <p class="text-sm text-gray-500 mt-1">Every donor grouped with contact, plan, place, and amount.</p>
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
                                        <button @click="exportData('excel'); showDownloadModal = false" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded flex-1" style="background-color: #16a34a; color: white;"><i class="fa-solid fa-file-excel mr-1"></i> Excel</button>
                                        <button @click="exportData('pdf'); showDownloadModal = false" class="bg-red-600 hover:bg-red-700 text-white text-xs px-3 py-1.5 rounded flex-1" style="background-color: #dc2626; color: white;"><i class="fa-solid fa-file-pdf mr-1"></i> PDF</button>
                                    </div>
                                    <button @click="exportData('copy'); showDownloadModal = false" class="bg-gray-800 hover:bg-black text-white text-xs px-3 py-1.5 rounded w-full" style="background-color: #1f2937; color: white;"><i class="fa-solid fa-table mr-1"></i> Copy as Table</button>
                                    <button @click="exportData('whatsapp'); showDownloadModal = false" class="bg-[#25D366] hover:bg-[#128C7E] text-white text-xs px-3 py-1.5 rounded w-full" style="background-color: #25D366; color: white;"><i class="fa-brands fa-whatsapp mr-1"></i> Copy for WhatsApp</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" id="donorsTableContainer">
                        <?php
                        // Fast Mode block removed as remaining data loads automatically in background
                        ?>
                        <div class="p-4 border-b border-gray-100 bg-cyan-50/50 flex flex-wrap gap-3 items-center justify-between">
                            <div class="flex flex-wrap gap-3 items-center w-full sm:w-auto flex-1">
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

                                <select x-model="sortOrder" @change="sortRows" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2 outline-none border font-semibold">
                                    <option value="Default">Default Sort</option>
                                    <option value="High to Low">High to Low Amount</option>
                                    <option value="Without One Time">Without One Time Payment</option>
                                    <option value="Without 10 Month">Without 10 Month Completed</option>
                                    <option value="One Time & 10 Month">One Time Payment & 10 Month Completed</option>
                                    <option value="Without One Time & 10 Month">Without One Time & 10 Month Completed</option>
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

                    <!-- Renew Donation Modal -->
                    <div x-show="renewModalOpen" class="fixed inset-0 z-[100] bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="renewModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-md mx-auto overflow-hidden shadow-2xl text-left border border-gray-100">
                            <div class="modal-header-gradient p-4 sm:p-5 flex justify-between items-center text-white shadow-md">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-lg bg-white/15 flex items-center justify-center text-white text-sm">
                                        <i class="fa-solid fa-arrows-rotate"></i>
                                    </div>
                                    <h3 class="font-display font-bold text-lg text-white">Renew Donation</h3>
                                </div>
                                <button @click="renewModalOpen = false" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition">
                                    <i class="fa-solid fa-xmark text-lg"></i>
                                </button>
                            </div>
                            <div class="p-6">
                                <p class="text-sm text-gray-700 mb-4 font-medium">Renewing plan for <strong class="text-gray-950 font-bold" x-text="renewData.name"></strong> (<span class="font-bold text-blue-700" x-text="renewData.plan || 'No Plan'"></span>).</p>
                                
                                <div class="mb-5">
                                    <label class="block text-xs font-bold text-gray-800 uppercase tracking-wider mb-2">Select Month(s) to Renew *</label>
                                    <div class="grid grid-cols-5 gap-2">
                                        <template x-for="m in ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar']">
                                            <button type="button" 
                                                    @click="toggleRenewMonth(m)"
                                                    :disabled="renewData.paidMonths.includes(m)"
                                                    class="month-btn transition-all flex flex-col items-center justify-center p-2 rounded-xl border text-xs font-bold"
                                                    :class="renewData.paidMonths.includes(m) 
                                                        ? 'is-paid cursor-not-allowed opacity-80' 
                                                        : (renewData.selectedMonths.includes(m) 
                                                            ? 'is-selected shadow-md scale-105 font-black' 
                                                            : 'hover:border-blue-500 hover:bg-blue-50/50')"
                                                    :style="renewData.paidMonths.includes(m) 
                                                        ? 'background-color: #f1f5f9 !important; border-color: #cbd5e1 !important; color: #64748b !important;' 
                                                        : (renewData.selectedMonths.includes(m) 
                                                            ? 'background-color: #2563eb !important; border-color: #1d4ed8 !important; color: #ffffff !important; box-shadow: 0 4px 14px -1px rgba(37, 99, 235, 0.45) !important;' 
                                                            : 'background-color: #ffffff !important; border-color: #d1d5db !important; color: #1e293b !important;')">
                                                <span x-text="m" class="font-bold text-xs" :style="renewData.selectedMonths.includes(m) && !renewData.paidMonths.includes(m) ? 'color: #ffffff !important;' : (renewData.paidMonths.includes(m) ? 'color: #64748b !important;' : 'color: #1e293b !important;')"></span>
                                                <span x-show="renewData.paidMonths.includes(m)" class="month-paid-tag text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300 mt-1">Paid</span>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="mt-3 p-2.5 rounded-xl bg-blue-50 border border-blue-200/80 text-xs font-semibold text-blue-900 flex items-center gap-2" x-show="renewData.selectedMonths.length > 0">
                                        <i class="fa-solid fa-circle-check text-blue-600"></i>
                                        <span x-text="'Selected: ' + renewData.selectedMonths.join(', ') + ' (' + renewData.selectedMonths.length + ' Month' + (renewData.selectedMonths.length > 1 ? 's' : '') + ')'"></span>
                                    </div>
                                    <div class="mt-2 text-xs font-semibold text-amber-600" x-show="renewData.selectedMonths.length === 0">
                                        Please select at least one month
                                    </div>
                                </div>

                                <div class="mb-6">
                                    <label class="block text-xs font-bold text-gray-800 uppercase tracking-wider mb-1.5">Total Amount (₹) *</label>
                                    <div class="relative">
                                        <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-600 font-bold text-base">₹</span>
                                        <input type="number" x-model="renewData.amount" class="w-full border border-gray-300 rounded-xl pl-8 pr-4 py-2.5 text-base font-bold text-gray-950 outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-sm" placeholder="Enter amount">
                                    </div>
                                </div>

                                <div class="flex justify-end gap-3 pt-2">
                                    <button @click="renewModalOpen = false" class="px-5 py-2.5 text-sm font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-xl transition">Cancel</button>
                                    <button @click="saveRenew()" class="px-6 py-2.5 text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-md transition flex items-center gap-2"><i class="fa-solid fa-check"></i> Save Renew</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Month Receipt Modal -->
                    <div x-show="monthReceiptModalOpen" class="fixed inset-0 z-[100] bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="monthReceiptModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-sm mx-auto overflow-hidden shadow-2xl relative max-h-[95vh] flex flex-col border border-gray-100">
                            <div class="modal-header-gradient p-4 text-center text-white flex-shrink-0 relative">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-receipt mr-2"></i>Receipt Details</h3>
                                <button @click="monthReceiptModalOpen = false" class="absolute top-4 right-4 text-white/80 hover:text-white transition"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-4 sm:p-6 overflow-y-auto">
                                <div id="receipt-capture-class" class="bg-indigo-50/20 rounded-2xl overflow-hidden shadow-inner mb-6 border border-indigo-100/40 relative">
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
                                    <button @click="monthReceiptModalOpen = false" class="sm:col-span-2 w-full bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 px-4 rounded-xl transition shadow-sm mt-2">
                                        Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Edit Payment Modal -->
                    <div x-show="editPaymentModalOpen" class="fixed inset-0 z-[100] bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition @click.self="editPaymentModalOpen = false">
                        <div class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-md mx-auto overflow-hidden shadow-2xl relative max-h-[95vh] flex flex-col border border-gray-100">
                            <div class="modal-header-gradient p-4 text-center text-white flex-shrink-0 relative">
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
                                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Months Paid (Select all that apply) *</label>
                                    <div class="grid grid-cols-5 gap-2 mt-1">
                                        <template x-for="m in ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar']">
                                            <button type="button" @click="if(editFormData.months.includes(m)){ editFormData.months = editFormData.months.filter(x => x !== m) } else { editFormData.months.push(m) }"
                                                    class="month-btn transition-all flex flex-col items-center justify-center p-2 rounded-xl border text-xs font-bold"
                                                    :class="editFormData.months.includes(m) ? 'is-selected shadow-md scale-105 font-black' : 'hover:border-blue-500 hover:bg-blue-50/50'"
                                                    :style="editFormData.months.includes(m) ? 'background-color: #2563eb !important; border-color: #1d4ed8 !important; color: #ffffff !important;' : 'background-color: #ffffff !important; border-color: #d1d5db !important; color: #1e293b !important;'">
                                                <span x-text="m" class="font-bold text-xs" :style="editFormData.months.includes(m) ? 'color: #ffffff !important;' : 'color: #1e293b !important;'"></span>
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
                    

                <!-- MY RECEIPTS TAB -->
                <div x-show="currentTab === 'my_receipts'" x-transition style="display: none;">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-2">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">My Receipts</h2>
                            <p class="text-sm text-gray-500 mt-1">View and download your official class collection receipts.</p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl shadow-sm border border-gray-150 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                                        <th class="py-4 px-6 font-bold">Receipt No</th>
                                        <th class="py-4 px-6 font-bold">Month</th>
                                        <th class="py-4 px-6 font-bold">Amount</th>
                                        <th class="py-4 px-6 font-bold">Date</th>
                                        <th class="py-4 px-6 font-bold text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    <?php
                                    // Check if table exists first to avoid error if missing
                                    $ho_exist = $conn->query("SHOW TABLES LIKE 'class_handovers'");
                                    if ($ho_exist && $ho_exist->num_rows > 0) {
                                        $ho_q = $conn->query("SELECT * FROM class_handovers WHERE class_name = '" . $conn->real_escape_string($leader_class) . "' ORDER BY created_at DESC");
                                        if ($ho_q && $ho_q->num_rows > 0):
                                            while ($ho = $ho_q->fetch_assoc()):
                                    ?>
                                    <tr class="hover:bg-gray-50 transition">
                                        <td class="py-4 px-6 font-bold text-gray-900"><?php echo htmlspecialchars($ho['receipt_no']); ?></td>
                                        <td class="py-4 px-6 font-semibold text-indigo-600"><?php echo htmlspecialchars($ho['handover_month']); ?></td>
                                        <td class="py-4 px-6 font-black text-emerald-600">&#8377;<?php echo number_format($ho['amount']); ?></td>
                                        <td class="py-4 px-6 text-gray-600 text-xs font-medium"><?php echo date('d M Y, h:i A', strtotime($ho['created_at'])); ?></td>
                                        <td class="py-4 px-6 text-right">
                                            <a href="print_handover_receipt.php?id=<?php echo $ho['id']; ?>" target="_blank" class="inline-flex items-center gap-2 bg-indigo hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg text-xs shadow-sm transition-colors">
                                                <i class="fa-solid fa-download"></i> View & Download
                                            </a>
                                        </td>
                                    </tr>
                                    <?php 
                                            endwhile; 
                                        else: 
                                            echo '<tr><td colspan="5" class="py-12 text-center text-gray-500"><div class="mb-3 text-3xl text-gray-300"><i class="fa-solid fa-receipt"></i></div><p class="font-medium">No receipts found yet.</p></td></tr>';
                                        endif; 
                                    } else {
                                        echo '<tr><td colspan="5" class="py-12 text-center text-gray-500"><p class="font-medium">Receipts module not initialized.</p></td></tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </main>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('receiversData', () => ({
                filter: 'all',
                allCampaigners: <?php echo json_encode($all_receivers_data); ?>,
                copyColumns: {
                    hn: true,
                    name: true,
                    phone: true,
                    status: false,
                    donors: true,
                    collected: true
                },
                get filteredCampaigners() {
                    let filtered = this.allCampaigners.filter(r => {
                        if(this.filter === 'all') return true;
                        if(this.filter === 'started') return r.donors > 0;
                        if(this.filter === 'not_started') return r.donors == 0;
                        if(this.filter === 'target_completed') return r.donors >= 2;
                        if(this.filter === 'not_target_completed') return r.donors < 2;
                        return true;
                    });
                    
                    return filtered.sort((a, b) => {
                        let aHn = parseInt(a.hn_number) || 0;
                        let bHn = parseInt(b.hn_number) || 0;
                        return aHn - bHn;
                    });
                },
                exportData(type) {
                    let headers = [];
                    if(this.copyColumns.hn) headers.push("HN Number");
                    if(this.copyColumns.name) headers.push("Campaigner Name");
                    if(this.copyColumns.phone) headers.push("Phone Number");
                    if(this.copyColumns.status) headers.push("Status");
                    if(this.copyColumns.donors) headers.push("Donors Count");
                    if(this.copyColumns.collected) headers.push("Collected Amount");
                    
                    let data = [headers];
                    
                    let sortedCampaigners = [...this.filteredCampaigners].sort((a, b) => {
                        let aHn = parseInt(a.hn_number) || 0;
                        let bHn = parseInt(b.hn_number) || 0;
                        return aHn - bHn;
                    });
                    
                    sortedCampaigners.forEach(r => {
                        let row = [];
                        let phoneStr = r.phone ? r.phone : "No Phone";
                        
                        if(this.copyColumns.hn) row.push(r.hn_number);
                        if(this.copyColumns.name) row.push(r.name);
                        if(this.copyColumns.phone) row.push(phoneStr);
                        if(this.copyColumns.status) row.push(r.status);
                        if(this.copyColumns.donors) row.push(r.donors);
                        if(this.copyColumns.collected) row.push(r.status === 'Started' ? parseFloat(r.collected) : 0);
                        
                        data.push(row);
                    });
                    
                    let fileName = '<?php echo $leader_class; ?>_Campaigners_List_' + this.filter;

                    if(type === 'excel') {
                        let ws = XLSX.utils.aoa_to_sheet(data);
                        let wb = XLSX.utils.book_new();
                        XLSX.utils.book_append_sheet(wb, ws, 'Campaigners');
                        XLSX.writeFile(wb, fileName + '.xlsx');
                    } else if(type === 'pdf') {
                        const jsPDF = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
                        const doc = new jsPDF({ orientation: 'landscape' });
                        doc.text('<?php echo $leader_class; ?> Campaigners Report (' + this.filter.replace(/_/g, ' ').toUpperCase() + ')', 14, 15);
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
                        doc.save(fileName + '.pdf');
                    } else if(type === 'copy') {
                        let text = data.map(row => row.join("\t")).join("\n");
                        navigator.clipboard.writeText(text).then(() => {
                            alert("Table data copied to clipboard! You can paste it into Excel or Word.");
                        }).catch(err => {
                            alert("Failed to copy data. Please try again.");
                        });
                    } else if(type === 'whatsapp') {
                        let text = data[0].join(" - ") + "\n\n";
                        let bodyLines = data.slice(1).map(row => {
                            return row.map((val, i) => {
                                if (headers[i] === "HN" || headers[i] === "Donors Count" || headers[i] === "Collected Amount") {
                                    return `*${val}*`;
                                }
                                return val;
                            }).join(" | ");
                        });
                        text += bodyLines.join("\n");
                        navigator.clipboard.writeText(text).then(() => {
                            alert("Data copied to clipboard! You can now paste it in WhatsApp.");
                        }).catch(err => {
                            alert("Failed to copy data. Please try again.");
                        });
                    }
                }
            }));
        });
        
        const dailyStatsData = <?php echo json_encode($daily_stats); ?>;
        
        document.addEventListener('DOMContentLoaded', function() {
            const dailyCanvas = document.getElementById('classDailyCollectionChart');
            if (dailyCanvas && dailyStatsData.length > 0) {
                const dailyCtx = dailyCanvas.getContext('2d');
                
                const labels = dailyStatsData.map(d => {
                    const date = new Date(d.date);
                    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' });
                });
                const receivedData = dailyStatsData.map(d => parseFloat(d.received));
                const pendingData = dailyStatsData.map(d => parseFloat(d.pending));
                
                new Chart(dailyCtx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Received',
                                data: receivedData,
                                backgroundColor: '#10b981', // Emerald 500
                                borderRadius: 4,
                                barPercentage: 0.6,
                                categoryPercentage: 0.8
                            },
                            {
                                label: 'Pending',
                                data: pendingData,
                                backgroundColor: '#fbbf24', // Amber 400
                                borderRadius: 4,
                                barPercentage: 0.6,
                                categoryPercentage: 0.8
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) {
                                            label += ': ';
                                        }
                                        if (context.parsed.y !== null) {
                                            label += new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(context.parsed.y);
                                        }
                                        return label;
                                    }
                                }
                            },
                            legend: {
                                position: 'top',
                                align: 'end',
                                labels: {
                                    usePointStyle: true,
                                    boxWidth: 8
                                }
                            }
                        },
                        scales: {
                            x: {
                                stacked: true,
                                grid: { display: false }
                            },
                            y: {
                                stacked: true,
                                border: { display: false },
                                grid: {
                                    color: 'rgba(0,0,0,0.05)'
                                },
                                ticks: {
                                    callback: function(value) {
                                        if (value >= 1000) {
                                            return '\u20b9' + (value / 1000) + 'k';
                                        }
                                        return '\u20b9' + value;
                                    }
                                }
                            }
                        }
                    }
                });
            }
        });
    </script>
    <script>
        function verifyTab() {
            return {
                searchQuery: '',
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
                                        <button onclick="document.dispatchEvent(new CustomEvent('unverify-receipt', {detail: {id: ${donationId}, btn: this}}))" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
                                    `;
                                    btn.parentNode.replaceChild(div, btn);
                                } else {
                                    window.dispatchEvent(new CustomEvent('refresh-donors'));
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
                }
            }
        }
        function downloadDonorsReport() {
            const element = document.getElementById('donorsTableContainer');
            const opt = {
                margin: 0.5,
                filename: 'Donors_Directory_<?php echo addslashes($leader_class); ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'landscape' }
            };
            
            const titleDiv = document.createElement('div');
            titleDiv.innerHTML = '<h2 style="text-align:center; font-family:sans-serif; margin-bottom: 20px;">Donors Directory - <?php echo addslashes($leader_class); ?></h2>';
            element.insertBefore(titleDiv, element.firstChild);
            
            html2pdf().set(opt).from(element).save().then(() => {
                titleDiv.remove();
            });
        }

        function downloadDonorsExcel() {
            let data = [['HN', 'Campaigner', 'Donor Name', 'Place', 'Phone', 'WhatsApp', 'Amount', 'Plan', 'Verification Status']];
            const rows = document.querySelectorAll('.donors-tbody .donor-row');
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    let cells = row.querySelectorAll('td');
                    let hnInfo = cells[0].innerText.split('\n');
                    let donorInfo = cells[1].innerText.split('\n');
                    let contactInfo = cells[2].innerText.split('\n');
                    let amountInfo = cells[3].innerText.split('\n');
                    let statusInfo = cells[4].innerText.replace(/\n/g, ' ').trim();
                    data.push([
                        hnInfo[0], 
                        hnInfo[1] || '', 
                        donorInfo[0], 
                        donorInfo[1] || '', 
                        contactInfo[0], 
                        contactInfo[1] || '', 
                        amountInfo[0].replace(/[^\d.-]/g, ''), 
                        amountInfo[1] || '', 
                        statusInfo.includes('Unverified') ? 'Unverified' : 'Verified'
                    ]);
                }
            });
            let ws = XLSX.utils.aoa_to_sheet(data);
            let wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Donors');
            XLSX.writeFile(wb, 'Donors_Directory_<?php echo addslashes($leader_class); ?>.xlsx');
        }

        function copyDonorsForWhatsApp() {
            const rows = document.querySelectorAll('.donors-tbody .donor-row');
            let text = "*AL MAHABBAH - Donors Directory (" + "<?php echo addslashes($leader_class); ?>" + ")*\n\n";
            let count = 1;
            let totalAmount = 0;
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    let cells = row.querySelectorAll('td');
                    let hnInfo = cells[0].innerText.split('\n');
                    let donorInfo = cells[1].innerText.split('\n');
                    let amountInfo = cells[3].innerText.split('\n');
                    const name = donorInfo[0];
                    const campaigner = hnInfo[1] || '';
                    const hn = hnInfo[0] || '';
                    const amountStr = amountInfo[0].replace(/[^\d.-]/g, '');
                    const amount = parseFloat(amountStr) || 0;
                    totalAmount += amount;
                    
                    text += `*${count}. ${name}*\n`;
                    text += `Amount: Rs.${amount} | Campaigner: ${campaigner} (HN: ${hn})\n\n`;
                    count++;
                }
            });
            text += `*Total Donors:* ${count - 1}\n`;
            text += `*Total Amount:* Rs.${totalAmount}\n`;
            
            navigator.clipboard.writeText(text).then(() => {
                alert('Donor details copied for WhatsApp!');
            }).catch(err => {
                alert('Failed to copy: ' + err);
            });
        }
        
        document.addEventListener('unverify-receipt', function(e) {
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
                    if(d.success) { 
                        window.dispatchEvent(new CustomEvent('refresh-donors'));
                    }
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








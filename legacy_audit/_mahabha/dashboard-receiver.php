<?php
require_once 'config.php';
// Fetch uploaded fonts for dynamic @font-face rules
$uploaded_fonts = [];
$fonts_res = $conn->query("SELECT DISTINCT font_family, font_weight, file_path FROM uploaded_fonts");
if ($fonts_res) {
    while ($f = $fonts_res->fetch_assoc()) {
        $uploaded_fonts[] = $f;
    }
}

$is_admin_view = false;
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true && isset($_GET['view_id'])) {
    $receiver_id = intval($_GET['view_id']);
    $is_admin_view = true;
    
    $res = $conn->query("SELECT * FROM receivers WHERE id = $receiver_id");
    if ($res && $row = $res->fetch_assoc()) {
        $receiver_name = $row['name'];
        $receiver_class = $row['class_name'];
        $receiver_reg = $row['reg_number'];
    } else {
        die("Campaigner not found");
    }
} else {
    if (!isset($_SESSION['receiver_id'])) {
        header('Location: login.php?role=receiver');
        exit;
    }

    $receiver_id = $_SESSION['receiver_id'];
    $receiver_name = $_SESSION['receiver_name'];
    $receiver_class = $_SESSION['receiver_class'];
    $receiver_reg = $_SESSION['receiver_reg'];
}

// 1. Consolidated Stats Query (4 queries into 1)
$stats_res = $conn->query("
    SELECT 
        COALESCE(SUM(CASE WHEN status = 'Received' THEN amount ELSE 0 END), 0) as total_collected,
        COUNT(DISTINCT CASE WHEN status = 'Received' THEN LOWER(TRIM(donor_name)) ELSE NULL END) as total_donors,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN amount ELSE 0 END), 0) as pending_collected,
        COALESCE(SUM(CASE WHEN status = 'Received' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND created_at < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01') THEN amount ELSE 0 END), 0) as this_month_collected
    FROM donations 
    WHERE receiver_id = $receiver_id
");
$stats_row = ($stats_res && $stats_res->num_rows > 0) ? $stats_res->fetch_assoc() : [];
$total_collected = (float)($stats_row['total_collected'] ?? 0);
$total_donors = (int)($stats_row['total_donors'] ?? 0);
$pending_collected = (float)($stats_row['pending_collected'] ?? 0);
$this_month_collected = (float)($stats_row['this_month_collected'] ?? 0);
$total_with_pending_collected = $total_collected + $pending_collected;

// Fetch unread messages from admin
$unread_messages = [];
$msg_query = $conn->query("SELECT id, message, created_at FROM messages WHERE receiver_id = $receiver_id AND is_read = 0 ORDER BY created_at DESC");
if ($msg_query) {
    while($m = $msg_query->fetch_assoc()) {
        $unread_messages[] = $m;
    }
}

// Calculate Rank in Class (Cached with 60s TTL)
$class_rank = '-';
$class_rank_cache = function_exists('mahabha_cache_get') ? mahabha_cache_get('class_rankings_' . $receiver_class) : null;
if ($class_rank_cache === null) {
    $class_rank_cache = [];
    $rec_class_esc = $conn->real_escape_string($receiver_class);
    $rank_query = $conn->query("
        SELECT r.id, SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END) as total 
        FROM receivers r 
        LEFT JOIN donations d ON r.id = d.receiver_id
        WHERE r.class_name = '$rec_class_esc' 
        GROUP BY r.id 
        ORDER BY total DESC
    ");
    if ($rank_query) {
        $r_rank = 1;
        while($r = $rank_query->fetch_assoc()) {
            $class_rank_cache[$r['id']] = $r_rank++;
        }
    }
    if (function_exists('mahabha_cache_set')) {
        mahabha_cache_set('class_rankings_' . $receiver_class, $class_rank_cache, 60);
    }
}
$class_rank = $class_rank_cache[$receiver_id] ?? '-';

// Overall Rank (Cached with 60s TTL)
$overall_ranks = function_exists('mahabha_cache_get') ? mahabha_cache_get('all_students_ranks') : null;
if ($overall_ranks === null) {
    $overall_ranks = [];
    $overall_rank_query = $conn->query("
        SELECT r.id, COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END), 0) as total
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id
        GROUP BY r.id
        ORDER BY total DESC
    ");
    if ($overall_rank_query) {
        $o_rank = 1;
        while($r = $overall_rank_query->fetch_assoc()) {
            $overall_ranks[$r['id']] = $o_rank++;
        }
    }
    if (function_exists('mahabha_cache_set')) {
        mahabha_cache_set('all_students_ranks', $overall_ranks, 60);
    }
}
$overall_rank = $overall_ranks[$receiver_id] ?? '-';

// Leaderboards (Cached with 60s TTL)
$leaderboards_cache = function_exists('mahabha_cache_get') ? mahabha_cache_get('receiver_leaderboards') : null;
if ($leaderboards_cache !== null) {
    $top_students = $leaderboards_cache['top_students'];
    $top_classes = $leaderboards_cache['top_classes'];
    $muthawwal_standings = $leaderboards_cache['muthawwal_standings'];
} else {
    $top_students = [];
    $top_students_query = $conn->query("
        SELECT r.name, r.class_name, COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END), 0) as total, COUNT(d.id) as donors
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id
        GROUP BY r.id
        ORDER BY total DESC, donors DESC, r.name
        LIMIT 5
    ");
    if ($top_students_query) {
        while($row = $top_students_query->fetch_assoc()) {
            $top_students[] = $row;
        }
    }

    $top_classes = [];
    $top_classes_query = $conn->query("
        SELECT r.class_name, COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END), 0) as total, COUNT(DISTINCT r.id) as receivers, COUNT(d.id) as donors
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id
        GROUP BY r.class_name
        ORDER BY total DESC, donors DESC, r.class_name
    ");
    if ($top_classes_query) {
        while($row = $top_classes_query->fetch_assoc()) {
            $top_classes[] = $row;
        }
    }

    $muthawwal1_classes = "'UT3', 'UH3', 'S3', 'ID3', 'NF3', 'L3'";
    $muthawwal1_res = $conn->query("SELECT COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END), 0) as total, COUNT(d.id) as donors FROM donations d JOIN receivers r ON d.receiver_id = r.id WHERE r.class_name IN ($muthawwal1_classes)");
    $m1 = $muthawwal1_res ? $muthawwal1_res->fetch_assoc() : [];

    $muthawwal2_classes = "'UT4', 'UH4', 'S4', 'ID4', 'NF4', 'L4'";
    $muthawwal2_res = $conn->query("SELECT COALESCE(SUM(CASE WHEN d.status IN ('Received', 'Handed Over') THEN d.amount ELSE 0 END), 0) as total, COUNT(d.id) as donors FROM donations d JOIN receivers r ON d.receiver_id = r.id WHERE r.class_name IN ($muthawwal2_classes)");
    $m2 = $muthawwal2_res ? $muthawwal2_res->fetch_assoc() : [];

    $muthawwal_standings = [
        ['class_name' => 'Kulliyyah Salisa', 'total' => $m1['total'] ?? 0, 'donors' => $m1['donors'] ?? 0],
        ['class_name' => 'Kulliyyah Rabiah', 'total' => $m2['total'] ?? 0, 'donors' => $m2['donors'] ?? 0]
    ];
    usort($muthawwal_standings, function($a, $b) { return $b['total'] <=> $a['total']; });

    if (function_exists('mahabha_cache_set')) {
        mahabha_cache_set('receiver_leaderboards', [
            'top_students' => $top_students,
            'top_classes' => $top_classes,
            'muthawwal_standings' => $muthawwal_standings
        ], 60);
    }
}

$receipt_settings = [];
$receipt_settings_query = $conn->query("SELECT * FROM receipt_settings");
if ($receipt_settings_query) {
    while($row = $receipt_settings_query->fetch_assoc()) {
        $receipt_settings[$row['key_name']] = $row;
    }
}

// Calculate New vs Renew Collected amounts & build unique donors list in 1 single pass
$new_collected = 0;
$renew_collected = 0;
$seen_donors = [];
$unique_donors_map = [];

$donations_chronological = $conn->query("
    SELECT donor_name, donor_phone, donor_whatsapp, donor_address, month_plan, amount, initial_amount, status 
    FROM donations 
    WHERE receiver_id = $receiver_id 
    ORDER BY created_at ASC, id ASC
");

if ($donations_chronological) {
    while ($row = $donations_chronological->fetch_assoc()) {
        $dkey = strtolower(trim((string)$row['donor_name'])) . '_' . preg_replace('/\D+/', '', (string)(($row['donor_whatsapp'] ?: $row['donor_phone']) ?? ''));
        if ($row['status'] === 'Received') {
            $amt = (float)$row['amount'];
            $init_amt = isset($row['initial_amount']) && (float)$row['initial_amount'] > 0 ? (float)$row['initial_amount'] : $amt;
            
            if (!isset($seen_donors[$dkey])) {
                $seen_donors[$dkey] = true;
                $new_collected += $init_amt;
                if ($amt > $init_amt) {
                    $renew_collected += ($amt - $init_amt);
                }
            } else {
                $renew_collected += $amt;
            }
        }
        $unique_donors_map[$dkey] = [
            'name' => $row['donor_name'],
            'phone' => $row['donor_phone'],
            'whatsapp' => $row['donor_whatsapp'],
            'address' => $row['donor_address'],
            'plan' => $row['month_plan']
        ];
    }
}
$unique_donors = array_values($unique_donors_map);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Campaigner Dashboard | AL MAHABAH</title>
    <!-- Google Fonts (Inter + Space Grotesk + Anek Malayalam) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anek+Malayalam:wght@300;400;500;600;700;800&family=Inter:ital,opsz,wght@0,14..32,300..900;1,14..32,300..900&family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
                        display: ['"Space Grotesk"', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
                        heading: ['"Space Grotesk"', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
                        body: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
                    },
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
    <!-- PDF Export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <style>
    <?php foreach ($uploaded_fonts as $font): ?>
    @font-face {
        font-family: '<?php echo htmlspecialchars($font['font_family']); ?>';
        font-weight: <?php echo htmlspecialchars($font['font_weight']); ?>;
        src: url('<?php echo htmlspecialchars($font['file_path']); ?>');
        font-display: swap;
    }
    <?php endforeach; ?>
    @font-face {
        font-family: 'FKL-Dhikk-SemiBold';
        src: url('uploads/FKL-Dhikk-SemiBold.ttf') format('truetype');
        font-display: swap;
    }
    @font-face {
        font-family: 'FKL-Dhikk-Bold';
        src: url('uploads/FKL-Dhikk-Bold.ttf') format('truetype');
        font-display: swap;
    }
    .ml-font { font-family: 'Anek Malayalam', sans-serif; }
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
    </style>
    <!-- Custom CSS -->
    <link rel="stylesheet" href="styles.css?v=<?php echo file_exists(__DIR__ . '/styles.css') ? filemtime(__DIR__ . '/styles.css') : '2.5'; ?>">
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="bg-gray-50 antialiased font-sans" x-data="{ sidebarOpen: false, currentTab: 'dashboard', showReceipt: false, receiptData: {}, receiptImageUrl: '', showInstructions: localStorage.getItem('instructions_seen') !== 'true', showEditModal: false, editData: {} }">

    <div class="flex h-screen overflow-hidden">
        
        <!-- Instructions Notification Modal -->
        <div x-show="showInstructions" class="fixed inset-0 z-[9999] flex items-center justify-center p-3 md:p-4 bg-black/60 backdrop-blur-sm" x-cloak x-transition.opacity>
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-[90%] sm:max-w-2xl mx-auto max-h-[85vh] flex flex-col overflow-hidden" x-show="showInstructions" @click.away="showInstructions = false; localStorage.setItem('instructions_seen', 'true')" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-8 scale-95" x-transition:enter-end="opacity-100 translate-y-0 scale-100">
                <div class="bg-indigo p-3 md:p-4 sm:p-6 text-white flex justify-between items-center shrink-0">
                    <h2 class="text-lg md:text-2xl font-bold">Important Instructions</h2>
                    <button @click="showInstructions = false; localStorage.setItem('instructions_seen', 'true')" class="text-white/80 hover:text-white transition-colors" title="Close">
                        <i class="fa-solid fa-xmark text-xl"></i>
                    </button>
                </div>
                <div class="p-4 sm:p-8 ml-font overflow-y-auto flex-1">
                    <ol class="list-decimal pl-4 space-y-3 md:space-y-4 text-gray-700 text-sm md:text-lg leading-relaxed font-medium">
                        <li>പൊതുജനങ്ങളിൽ നിന്നും വരിക്കാരിൽ നിന്നും ശേഖരിക്കുന്ന തുക നിങ്ങളുടെ ബാങ്ക് അക്കൗണ്ടിലോ കൈകളിലോ പൂർണ്ണ ഉത്തരവാദിത്തത്തോടെ ഭദ്രമായി സൂക്ഷിക്കേണ്ടതാണ്.</li>
                        <li><strong>Advance Collection:</strong><br>താൽപര്യമുള്ള വരിക്കാരിൽ നിന്നും ഒന്നിലധികം മാസങ്ങളിലെ വരിസംഖ്യ ഒന്നിച്ചു (മുൻകൂറായി) കൈപ്പറ്റാവുന്നതാണ്.</li>
                        <li><strong>തുടർ ശേഖരണ സംവിധാനം:</strong><br>രണ്ടാം മാസം മുതൽ വരിക്കാരിൽ നിന്ന് വരിസംഖ്യ ശേഖരിക്കുന്നതിനായി പ്രത്യേക സമിതി പ്രവർത്തിക്കുന്നതാണ്. അതിനാൽ, തുക നേരിട്ട് ശേഖരിക്കുന്നതിൽ പ്രയാസം നേരിടുന്ന വിദ്യാർത്ഥികൾ ഇതുസംബന്ധിച്ച് ആശങ്കപ്പെടേണ്ടതില്ല.</li>
                    </ol>
                </div>
                <div class="p-3 md:p-4 sm:p-6 border-t border-gray-100 text-center shrink-0">
                    <button @click="showInstructions = false; localStorage.setItem('instructions_seen', 'true')" class="bg-indigo text-white font-bold py-2 px-8 md:py-3 md:px-10 rounded-xl shadow-lg hover:bg-royalblue transition-all font-sans text-sm md:text-base">
                        OK
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile sidebar backdrop -->
        <div x-show="sidebarOpen" class="fixed inset-0 z-20 transition-opacity bg-black bg-opacity-50 lg:hidden" @click="sidebarOpen = false"></div>

        <!-- Sidebar -->
        <div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'" class="fixed inset-y-0 left-0 z-30 w-64 overflow-y-auto transition duration-300 transform bg-indigo lg:translate-x-0 lg:static lg:inset-0 text-white shadow-2xl flex flex-col border-r border-indigo-800/30">
            <div class="flex items-center justify-center mt-8">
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

            <!-- Student Profile Summary -->
            <div class="mt-8 px-6 text-center">
                <img :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent('<?php echo addslashes($receiver_name); ?>') + '&background=F3723F&color=fff'" class="w-20 h-20 rounded-full mx-auto border-4 border-indigo-400 shadow-xl mb-3 transition-transform duration-300 hover:scale-105">
                <h3 class="font-bold text-lg text-cream"><?php echo htmlspecialchars($receiver_name); ?></h3>
                <p class="text-indigo-200 text-xs mt-0.5">Class <?php echo htmlspecialchars($receiver_class); ?> �€� ID: <?php echo htmlspecialchars($receiver_reg); ?></p>
                <div class="mt-3 inline-block px-3.5 py-1 bg-gradient-to-r from-sage/20 to-mint/20 border border-mint/30 text-mint rounded-full text-[10px] font-bold tracking-wider uppercase">
                    Approved Active
                </div>
            </div>

            <nav class="mt-10 px-4 flex-grow space-y-2">
                <a @click="currentTab = 'dashboard'; sidebarOpen = false" :class="{'bg-white/10 text-white border-l-4 border-coral font-semibold': currentTab === 'dashboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent': currentTab !== 'dashboard'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-chart-pie w-6"></i>
                    <span class="mx-2 text-sm">Dashboard</span>
                </a>
                <?php if(!$is_admin_view): ?>
                <a @click="currentTab = 'add'; sidebarOpen = false" :class="{'bg-gradient-accent text-white shadow-lg border-none': currentTab === 'add', 'bg-white/5 text-white/90 hover:bg-white/10': currentTab !== 'add'}" class="flex items-center px-4 py-3 rounded-lg cursor-pointer transition-all duration-300 font-bold my-3">
                    <i class="fa-solid fa-plus-circle w-6"></i>
                    <span class="mx-2 text-sm">Add Donation</span>
                </a>
                <?php endif; ?>
                <a @click="currentTab = 'history'; sidebarOpen = false" :class="{'bg-white/10 text-white border-l-4 border-coral font-semibold': currentTab === 'history', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent': currentTab !== 'history'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-clock-rotate-left w-6"></i>
                    <span class="mx-2 text-sm">My Collections</span>
                </a>
                <a @click="currentTab = 'leaderboard'; sidebarOpen = false" :class="{'bg-white/10 text-white border-l-4 border-coral font-semibold': currentTab === 'leaderboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent': currentTab !== 'leaderboard'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-solid fa-trophy w-6"></i>
                    <span class="mx-2 text-sm">Leaderboard</span>
                </a>
                <?php if(!$is_admin_view): ?>
                <a @click="currentTab = 'messages'; sidebarOpen = false" :class="{'bg-white/10 text-white border-l-4 border-coral font-semibold': currentTab === 'messages', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent': currentTab !== 'messages'}" class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                    <i class="fa-brands fa-whatsapp w-6"></i>
                    <span class="mx-2 text-sm">Messages</span>
                </a>
                <?php endif; ?>
            </nav>
            
            <?php if(!$is_admin_view): ?>
            <div class="p-4">
                <a href="login.php?role=receiver" class="flex items-center px-4 py-3 text-crimson hover:text-white hover:bg-crimson/20 border border-transparent hover:border-crimson/35 rounded-lg transition-all w-full">
                    <i class="fa-solid fa-arrow-right-from-bracket w-6"></i>
                    <span class="mx-2 font-semibold text-sm">Logout</span>
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- Main Content -->
        <div class="flex flex-col flex-1 min-w-0 overflow-hidden">
            <!-- Header -->
            <header class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-4 bg-white border-b border-indigo-50 glass-nav z-10">
                <div class="flex items-center min-w-0">
                    <button @click="sidebarOpen = true" class="text-gray-500 focus:outline-none lg:hidden mr-4">
                        <i class="fa-solid fa-bars text-xl"></i>
                    </button>
                    <h2 class="text-lg sm:text-xl font-extrabold text-indigo truncate" x-text="
                        currentTab === 'dashboard' ? 'Overview' : 
                        currentTab === 'add' ? 'New Donation Entry' : 
                        currentTab === 'history' ? 'Collection History' : 
                        currentTab === 'leaderboard' ? 'Class Leaderboard' : 
                        currentTab === 'messages' ? 'Messages' : 'Overview'
                    ">Overview</h2>
                </div>
                
                <div class="flex items-center gap-2 sm:gap-4">
                    <button @click="showInstructions = true" class="text-indigo hover:text-royalblue hover:bg-indigo-50 p-2 rounded-full transition-colors flex items-center justify-center shadow-sm border border-indigo-100 bg-white" title="View Instructions">
                        <i class="fa-solid fa-circle-info text-lg"></i>
                    </button>
                    <?php if($is_admin_view): ?>
                    <button onclick="window.close()" class="btn-primary text-sm px-3 sm:px-4 py-2 rounded-xl flex items-center justify-center gap-2 shadow-md whitespace-nowrap bg-red-500 hover:bg-red-600">
                        <i class="fa-solid fa-xmark"></i>
                        <span>Close View</span>
                    </button>
                    <?php else: ?>
                    <button @click="currentTab = 'add'" class="receiver-new-entry btn-primary text-sm px-3 sm:px-4 py-2 rounded-xl flex items-center justify-center gap-2 shadow-md whitespace-nowrap">
                        <i class="fa-solid fa-circle-plus"></i>
                        <span>New Entry</span>
                    </button>
                    <?php endif; ?>
                    <div class="flex items-center gap-2 cursor-pointer bg-indigo-50/50 py-1.5 px-3 rounded-full border border-indigo-100/50 hover:bg-indigo-50 transition-colors">
                        <img :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent('<?php echo addslashes($receiver_name); ?>') + '&background=5C4D9A&color=fff'" class="w-8 h-8 rounded-full border-2 border-white shadow-sm">
                        <span class="text-sm font-bold text-indigo hidden sm:block"><?php echo htmlspecialchars(explode(' ', $receiver_name)[0]); ?></span>
                    </div>
                </div>
            </header>

            <!-- Main view -->
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 islamic-pattern-bg p-4 sm:p-6">
                
                <!-- Admin Messages / Alerts -->
                <?php if(count($unread_messages) > 0): ?>
                <div class="mb-6 space-y-3" x-data="{
                    markAsRead(id, el) {
                        const formData = new FormData();
                        formData.append('message_id', id);
                        fetch('api_mark_message_read.php', { method: 'POST', body: formData })
                            .then(res => res.json())
                            .then(data => { if(data.success) el.remove(); });
                    }
                }">
                    <?php foreach($unread_messages as $msg): ?>
                    <div class="bg-indigo-50 border border-indigo text-indigo px-4 py-3 rounded-xl relative shadow-sm flex items-start gap-3">
                        <i class="fa-solid fa-bell text-xl mt-1"></i>
                        <div class="flex-1">
                            <h4 class="font-bold text-sm">Message from Admin <span class="text-xs font-normal text-indigo-500/80 ml-2"><?php echo date('d M Y, h:i A', strtotime($msg['created_at'])); ?></span></h4>
                            <p class="text-sm mt-0.5 whitespace-pre-wrap"><?php echo htmlspecialchars($msg['message']); ?></p>
                        </div>
                        <button type="button" @click="markAsRead(<?php echo $msg['id']; ?>, $el.parentElement)" class="text-indigo hover:text-royalblue font-semibold text-xs whitespace-nowrap bg-indigo-100 hover:bg-indigo-200 px-3 py-1.5 rounded-lg transition-colors">
                            <i class="fa-solid fa-check mr-1"></i> Mark as Read
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- DASHBOARD TAB -->
                <div x-show="currentTab === 'dashboard'" x-transition class="min-w-0">
                    
                    <!-- Overall Total Progress Section -->
                    <div class="bg-gradient-to-r from-indigo to-magenta rounded-2xl p-4 sm:p-6 text-white mb-6 sm:mb-8 shadow-lg relative overflow-hidden">
                        <div class="absolute -right-10 -top-10 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
                        <div class="relative z-10 flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                            <div>
                                <h3 class="text-sm font-bold uppercase tracking-wider text-indigo-100 mb-1">Total Expected Collection</h3>
                                <h2 class="text-3xl sm:text-4xl font-black">&#8377; <?php echo number_format($total_with_pending_collected, 2); ?></h2>
                            </div>
                            <div class="flex gap-6 sm:text-right">
                                <div>
                                    <p class="text-xs text-indigo-200 uppercase tracking-widest font-bold">Collected</p>
                                    <p class="text-xl font-bold text-emerald-300">&#8377; <?php echo number_format($total_collected, 2); ?></p>
                                </div>
                                <div>
                                    <p class="text-xs text-indigo-200 uppercase tracking-widest font-bold">Not Received</p>
                                    <p class="text-xl font-bold text-yellow-300">&#8377; <?php echo number_format($pending_collected, 2); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6 sm:mb-8">
                        <!-- Stat Card 1 -->
                        <div class="bg-gradient-to-br from-mint/5 to-sage/15 rounded-2xl p-4 sm:p-6 border border-mint/20 hover-float">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center text-mint shadow-sm border border-mint/10">
                                    <i class="fa-solid fa-wallet"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Total Collected</p>
                            <h3 class="text-3xl font-extrabold text-indigo">&#8377; <?php echo number_format($total_collected, 2); ?></h3>
                        </div>
                        <!-- Stat Card 2 -->
                        <div class="bg-gradient-to-br from-sky/5 to-indigo/15 rounded-2xl p-4 sm:p-6 border border-sky/20 hover-float relative overflow-hidden">
                            <div class="flex items-center justify-between mb-3">
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center text-sky shadow-sm border border-sky/10">
                                    <i class="fa-solid fa-users"></i>
                                </div>
                                <div class="flex gap-2">
                                    <?php if($total_donors >= 10): ?>
                                        <div class="animate-bounce bg-gradient-to-r from-yellow-400 to-yellow-600 text-white text-xs font-black px-2.5 py-1 rounded-full shadow-lg shadow-yellow-500/30 border border-yellow-300 flex items-center gap-1" title="Maximum Target Completed!">
                                            <i class="fa-solid fa-crown"></i> MAXIMUM
                                        </div>
                                    <?php elseif($total_donors >= 2): ?>
                                        <div class="bg-emerald-500 text-white text-xs font-black px-2 py-1 rounded-full shadow-md flex items-center gap-1 border border-emerald-400" title="Minimum Target Reached!">
                                            <i class="fa-solid fa-check-circle"></i> MINIMUM
                                        </div>
                                    <?php else: ?>
                                        <div class="bg-white text-orange-500 text-[10px] font-bold px-2 py-1 rounded-full border border-orange-200 flex items-center gap-1 shadow-sm" title="Target Incomplete">
                                            <i class="fa-solid fa-spinner fa-spin-pulse"></i> <?php echo (2 - $total_donors); ?> to go
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-0.5">Total Donors</p>
                            <div class="flex items-end gap-2">
                                <?php 
                                $current_target = ($total_donors < 2) ? 2 : 10;
                                $progress_percent = min(100, ($total_donors / $current_target) * 100);
                                $target_label = ($total_donors < 2) ? '2 minimum' : '10 maximum';
                                ?>
                                <h3 class="text-3xl font-extrabold text-indigo"><?php echo $total_donors; ?></h3>
                                <span class="text-xs font-semibold text-gray-400 mb-1.5">/ <?php echo $target_label; ?></span>
                            </div>
                            <!-- Progress Bar -->
                            <div class="mt-3">
                                <div class="w-full bg-indigo-100 rounded-full h-1.5 relative overflow-hidden">
                                    <div class="<?php echo $total_donors < $current_target ? ($total_donors < 2 ? 'bg-gradient-to-r from-orange-400 to-orange-500' : 'bg-gradient-to-r from-mint to-emerald-500') : 'bg-gradient-to-r from-emerald-400 to-emerald-600'; ?> h-1.5 rounded-full transition-all duration-1000" style="width: <?php echo $progress_percent; ?>%"></div>
                                </div>
                                <div class="flex justify-between mt-1 text-[10px] font-bold text-gray-400 px-0.5">
                                    <span>0</span>
                                    <span class="<?php echo $total_donors >= 2 ? 'text-emerald-600' : 'text-orange-600'; ?> text-center ml-2">Target: <?php echo $current_target; ?></span>
                                    <span><?php echo $current_target; ?></span>
                                </div>
                            </div>
                        </div>
                        <!-- Stat Card 3 -->
                        <div class="bg-gradient-to-br from-magenta/5 to-crimson/15 rounded-2xl p-4 sm:p-6 border border-magenta/20 hover-float">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center text-magenta shadow-sm border border-magenta/10">
                                    <i class="fa-solid fa-calendar-check"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Overall Rank</p>
                            <h3 class="text-3xl font-extrabold text-indigo">#<?php echo $overall_rank; ?></h3>
                        </div>
                        <!-- Stat Card 4 -->
                        <div class="bg-gradient-to-br from-coral/5 to-apricot/15 rounded-2xl p-4 sm:p-6 border border-coral/20 hover-float">
                            <div class="flex items-center justify-between mb-4">
                                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center text-coral shadow-sm border border-coral/10">
                                    <i class="fa-solid fa-medal"></i>
                                </div>
                            </div>
                            <p class="text-xs font-bold text-gray-400 tracking-wider uppercase mb-1">Class Rank</p>
                            <h3 class="text-3xl font-extrabold text-indigo"><?php echo $class_rank; ?></h3>
                        </div>
                    </div>

                    <div class="grid lg:grid-cols-2 gap-6 mb-6 sm:mb-8">
                        <div class="relative overflow-hidden rounded-2xl bg-gradient-primary p-4 sm:p-6 text-white shadow-xl">
                            <!-- Artistic Background Blobs -->
                            <div class="absolute -top-12 -right-12 w-40 h-40 bg-white/10 rounded-full filter blur-2xl"></div>
                            <div class="absolute -bottom-8 -left-8 w-32 h-32 bg-coral/20 rounded-full filter blur-xl"></div>
                            
                            <div class="relative z-10 flex items-center justify-between mb-5">
                                <div>
                                    <p class="text-[11px] uppercase tracking-[0.2em] text-cream font-bold opacity-90">Top Students</p>
                                    <h3 class="text-2xl font-extrabold mt-1 text-white">Leading Collectors</h3>
                                </div>
                                <div class="w-12 h-12 rounded-full bg-white/15 backdrop-blur flex items-center justify-center border border-white/20 shadow-lg">
                                    <i class="fa-solid fa-trophy text-peach text-xl animate-bounce"></i>
                                </div>
                            </div>
                            <div class="relative z-10 space-y-3">
                                <?php foreach($top_students as $i => $student): ?>
                                <div class="flex items-center gap-4 rounded-xl bg-white/10 border border-white/10 px-4 py-3 backdrop-blur transition-all duration-200 hover:bg-white/15">
                                    <div class="w-9 h-9 rounded-full bg-cream text-indigo flex items-center justify-center font-extrabold shadow-md shrink-0">#<?php echo $i + 1; ?></div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-sm md:text-base text-cream line-clamp-2 leading-tight break-words"><?php echo htmlspecialchars($student['name']); ?></p>
                                        <p class="text-[10px] md:text-xs text-indigo-100 opacity-80 truncate mt-0.5"><?php echo htmlspecialchars($student['class_name']); ?> · <?php echo (int)$student['donors']; ?> donors</p>
                                    </div>
                                    <div class="font-extrabold text-white whitespace-nowrap shrink-0 ml-1">&#8377;<?php echo number_format($student['total'], 0); ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div x-data="{ view: 'classes' }" x-init="setInterval(() => { view = view === 'classes' ? 'muthawwal' : 'classes' }, 5000)" class="relative overflow-hidden rounded-2xl bg-white shadow-xl border border-indigo-100/50 glass-card flex flex-col" style="min-height: 440px;">
                            <!-- Top Classes View -->
                            <div x-show="view === 'classes'" x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-4 sm:p-6 flex flex-col">
                                <div class="flex items-center justify-between mb-5">
                                    <div>
                                        <p class="text-[11px] uppercase tracking-[0.2em] text-indigo font-bold opacity-80">Overall Rankings</p>
                                        <h3 class="text-2xl font-extrabold text-indigo mt-1">Leaderboard</h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo flex items-center justify-center border border-indigo-100/40 shadow-inner">
                                        <i class="fa-solid fa-ranking-star text-xl"></i>
                                    </div>
                                </div>
                                <div class="space-y-3 flex-1 overflow-y-auto custom-scrollbar pr-2">
                                    <?php foreach($top_classes as $i => $class): ?>
                                    <div class="flex items-center gap-4 rounded-xl bg-indigo-50/40 border border-indigo-100/30 px-4 py-3 transition-all duration-200 hover:bg-indigo-50/80 group hover:shadow-md hover:-translate-y-1">
                                        <?php if($i == 0): ?>
                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-yellow-300 to-yellow-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(250,204,21,0.6)] animate-pulse shrink-0 ring-4 ring-yellow-400/30">
                                            <i class="fa-solid fa-medal text-lg"></i>
                                        </div>
                                        <?php elseif($i == 1): ?>
                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-gray-300 to-gray-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(156&#8377;63&#8377;75,0.6)] shrink-0 ring-4 ring-gray-400/30 transition-transform group-hover:scale-110">
                                            <i class="fa-solid fa-medal text-lg"></i>
                                        </div>
                                        <?php elseif($i == 2): ?>
                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-orange-400 to-orange-600 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(249&#8377;15,22,0.6)] shrink-0 ring-4 ring-orange-400/30 transition-transform group-hover:scale-110">
                                            <i class="fa-solid fa-medal text-lg"></i>
                                        </div>
                                        <?php else: ?>
                                        <div class="w-9 h-9 rounded-full bg-indigo text-white flex items-center justify-center font-bold shadow-md shrink-0">#<?php echo $i + 1; ?></div>
                                        <?php endif; ?>
                                        
                                        <div class="flex-1 min-w-0">
                                            <p class="font-bold text-indigo truncate"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                            <p class="text-xs text-gray-500 truncate"><?php echo (int)$class['receivers']; ?> receivers · <?php echo (int)$class['donors']; ?> donors</p>
                                        </div>
                                        <div class="font-extrabold text-indigo whitespace-nowrap shrink-0 ml-1">&#8377;<?php echo number_format($class['total'], 0); ?></div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <!-- Muthawwal Standing View -->
                            <div x-show="view === 'muthawwal'" x-cloak x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-4 sm:p-6 flex flex-col bg-gradient-to-br from-indigo-50/50 to-peach/10">
                                <div class="flex items-center justify-between mb-6 sm:mb-8">
                                    <div>
                                        <p class="text-[11px] uppercase tracking-[0.2em] text-indigo font-bold opacity-80">Live Updates</p>
                                        <h3 class="text-2xl font-extrabold text-indigo mt-1">Top Batches</h3>
                                    </div>
                                    <div class="w-12 h-12 rounded-full bg-yellow-100 text-yellow-600 flex items-center justify-center border border-yellow-200 shadow-inner">
                                        <i class="fa-solid fa-trophy text-xl"></i>
                                    </div>
                                </div>
                                <div class="space-y-5 flex-1 flex flex-col justify-center">
                                    <?php foreach($muthawwal_standings as $i => $class): ?>
                                    <div class="flex items-center gap-3 md:gap-4 rounded-xl bg-white border-2 <?php echo $i == 0 ? 'border-yellow-400/50 shadow-yellow-100' : 'border-gray-200 shadow-gray-100'; ?> px-4 py-4 md:px-5 md:py-4 transition-all duration-300 shadow-lg hover:-translate-y-1">
                                        <?php if($i == 0): ?>
                                        <div class="w-12 h-12 md:w-14 md:h-14 rounded-full bg-gradient-to-br from-yellow-300 to-yellow-500 text-white flex items-center justify-center font-bold shadow-[0_0_20px_rgba(250,204,21,0.8)] animate-pulse shrink-0 ring-4 ring-yellow-400/50">
                                            <i class="fa-solid fa-crown text-xl md:text-2xl"></i>
                                        </div>
                                        <?php else: ?>
                                        <div class="w-12 h-12 md:w-14 md:h-14 rounded-full bg-gradient-to-br from-gray-300 to-gray-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(156&#8377;63&#8377;75,0.6)] shrink-0 ring-4 ring-gray-400/30">
                                            <i class="fa-solid fa-medal text-lg md:text-xl"></i>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="flex-1 ml-2 min-w-0">
                                            <p class="font-black text-indigo text-lg md:text-xl uppercase leading-tight whitespace-normal"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                            <p class="text-xs text-gray-500 font-bold mt-1"><?php echo (int)$class['donors']; ?> donors</p>
                                        </div>
                                        <div class="flex flex-col items-end shrink-0 ml-2">
                                            <p class="text-[10px] text-indigo font-bold uppercase tracking-widest mb-1">Total</p>
                                            <div class="font-extrabold text-indigo text-xl md:text-2xl whitespace-nowrap">&#8377;<?php echo number_format($class['total'], 0); ?></div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-6 sm:mb-8 w-full overflow-hidden">
                        <div class="bg-white rounded-2xl shadow-xl border border-indigo-100/40 p-4 sm:p-6 glass-card">
                            <div class="flex justify-between items-center mb-6">
                                <h3 class="text-lg font-bold text-indigo">Recent Collections</h3>
                                <button @click="currentTab = 'history'" class="text-sm text-sky hover:text-indigo font-bold transition-colors">View All</button>
                            </div>
                            <div class="overflow-x-auto w-full">
                                <table class="w-full text-left border-collapse whitespace-nowrap min-w-[500px]">
                                    <thead>
                                        <tr class="bg-indigo-50/50 text-indigo text-xs uppercase tracking-wider">
                                            <th class="py-3.5 px-4 font-bold rounded-l-xl">Donor Name</th>
                                            <th class="py-3.5 px-4 font-bold">Amount</th>
                                            <th class="py-3.5 px-4 font-bold">Date</th>
                                            <th class="py-3.5 px-4 font-bold rounded-r-xl">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="text-sm divide-y divide-indigo-50/30">
                                        <?php
                                        $recent_query = $conn->query("SELECT * FROM donations WHERE receiver_id = $receiver_id ORDER BY created_at DESC LIMIT 5");
                                        if($recent_query && $recent_query->num_rows > 0):
                                            while($r = $recent_query->fetch_assoc()):
                                        ?>
                                        <tr class="hover:bg-indigo-50/20 transition-colors">
                                            <td class="py-3.5 px-4 font-medium text-gray-700"><?php echo htmlspecialchars($r['donor_name']); ?></td>
                                            <td class="py-3.5 px-4 font-bold text-mint">&#8377;<?php echo number_format($r['amount'], 2); ?></td>
                                            <td class="py-3.5 px-4 text-gray-400 text-xs"><?php echo date('M d, Y, h:i A', strtotime($r['created_at'])); ?></td>
                                            <td class="py-3.5 px-4">
                                                <button @click='openReceiptPreview(<?php echo htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8'); ?>)' class="text-xs bg-indigo-50 hover:bg-indigo hover:text-white text-indigo px-3 py-1.5 rounded-lg border border-indigo-100/50 transition-all font-semibold shadow-sm">View</button>
                                            </td>
                                        </tr>
                                        <?php endwhile; else: ?>
                                        <tr>
                                            <td colspan="4" class="py-12 text-center text-gray-500">
                                                <i class="fa-solid fa-receipt text-4xl mb-3 text-indigo-200"></i>
                                                <p class="font-medium text-gray-400">No collections yet.</p>
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ADD DONATION TAB -->
                <div x-show="currentTab === 'add'" x-transition style="display: none;">
                    <div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-xl border border-indigo-100/40 overflow-hidden relative glass-card animate-pulse-subtle">
                        <div class="h-2 bg-gradient-primary w-full"></div>
                        <div class="p-4 sm:p-6 sm:p-8">
                            <div class="flex items-center gap-4 mb-6 sm:mb-8 border-b border-indigo-50/50 pb-6">
                                <div class="w-14 h-14 bg-indigo-50 border border-indigo-100/60 rounded-full flex items-center justify-center text-indigo">
                                    <i class="fa-solid fa-file-invoice-dollar text-2xl"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-extrabold text-indigo">Upload Donation Data</h2>
                                    <p class="text-gray-500 text-sm mt-1">Generate an instant premium receipt for the donor.</p>
                                </div>
                            </div>

                            <!-- Collection Statistics Cards -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6 sm:mb-8">
                                <div class="bg-gradient-to-br from-indigo/5 to-indigo/15 border border-indigo/20 rounded-2xl p-4 text-center shadow-sm relative overflow-hidden">
                                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">New Collection</p>
                                    <h4 class="text-2xl font-black text-indigo">&#8377;<?php echo number_format($new_collected, 2); ?></h4>
                                </div>
                                <div class="bg-gradient-to-br from-mint/5 to-sage/15 border border-mint/20 rounded-2xl p-4 text-center shadow-sm relative overflow-hidden">
                                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Renew Collection</p>
                                    <h4 class="text-2xl font-black text-emerald-600">&#8377;<?php echo number_format($renew_collected, 2); ?></h4>
                                </div>
                                <div class="bg-gradient-to-br from-magenta/5 to-crimson/15 border border-magenta/20 rounded-2xl p-4 text-center shadow-sm relative overflow-hidden">
                                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Collection</p>
                                    <h4 class="text-2xl font-black text-indigo">&#8377;<?php echo number_format($total_collected, 2); ?></h4>
                                </div>
                            </div>

                            <form x-data="{ 
                                selectedAmount: '', 
                                selectedMonth: '<?php $cm = date('n'); echo ($cm == 4 || $cm == 5) ? '' : date('F'); ?>', 
                                customMonths: [], 
                                planType: '', 
                                isSubmitting: false,
                                showPasswordPrompt: false,
                                confirmPassword: '',
                                pendingFormData: null,
                                paidMonths: [],
                                entryType: 'new',
                                selectedDonorIndex: '',
                                uniqueDonors: <?php echo htmlspecialchars(json_encode($unique_donors), ENT_QUOTES, 'UTF-8'); ?>,
                                donorName: '',
                                donorPhone: '',
                                donorWhatsapp: '',
                                donorAddress: '',
                                customPlanAmount: '',
                                onDonorSelect(idx) {
                                    if (idx === '') {
                                        this.clearForm();
                                        return;
                                    }
                                    const donor = this.uniqueDonors[idx];
                                    this.donorName = donor.name;
                                    this.donorPhone = donor.phone;
                                    this.donorWhatsapp = donor.whatsapp;
                                    this.donorAddress = donor.address;
                                    
                                    if (donor.plan) {
                                        if (['100/month', '200/month', '250/month', '313/month', '500/month'].includes(donor.plan)) {
                                            this.planType = donor.plan;
                                            this.customPlanAmount = '';
                                        } else {
                                            this.planType = 'Custom';
                                            this.customPlanAmount = donor.plan.replace('/month', '');
                                        }
                                    } else {
                                        this.planType = '';
                                        this.customPlanAmount = '';
                                    }
                                    this.checkPaidMonths(this.donorPhone);
                                },
                                clearForm() {
                                    this.selectedDonorIndex = '';
                                    this.donorName = '';
                                    this.donorPhone = '';
                                    this.donorWhatsapp = '';
                                    this.donorAddress = '';
                                    this.planType = '';
                                    this.customPlanAmount = '';
                                    this.paidMonths = [];
                                },
                                checkPaidMonths(phone) {
                                    if(phone.length >= 10) {
                                        fetch('api_donor_paid_months.php?phone=' + encodeURIComponent(phone))
                                            .then(res => res.json())
                                            .then(data => {
                                                if(data.success) {
                                                    this.paidMonths = data.paid_months;
                                                    if (this.paidMonths.includes('june') && this.selectedMonth === 'June') {
                                                        this.selectedMonth = '';
                                                    }
                                                }
                                            });
                                    } else {
                                        this.paidMonths = [];
                                    }
                                },
                                submitForm(e) {
                                    if (this.isSubmitting) return;
                                    if (this.selectedMonth === 'Custom' && this.customMonths.length === 0) {
                                        alert('ദയവായി കുറഞ്ഞത് ഒരു മാസമെങ്കിലും സെലക്ട് ചെയ്യുക (Please select at least one month).');
                                        return;
                                    }
                                    this.isSubmitting = true;
                                    let formData = this.pendingFormData || new FormData(e.target || document.querySelector('#donationForm'));
                                    if (this.selectedMonth === 'Custom') {
                                        formData.set('donation_month', this.customMonths.join(', '));
                                    }
                                    if (this.confirmPassword) {
                                        formData.set('confirm_password', this.confirmPassword);
                                    }
                                    fetch('api_save_donation.php', {
                                        method: 'POST',
                                        body: formData
                                    })
                                    .then(res => res.text())
                                    .then(text => {
                                        let data;
                                        try {
                                            data = JSON.parse(text);
                                        } catch(err) {
                                            console.error('Invalid JSON response:', text);
                                            alert('Server Error: ' + text.substring(0, 150));
                                            this.isSubmitting = false;
                                            return;
                                        }
                                        this.isSubmitting = false;
                                        if(data.requires_password) {
                                            this.pendingFormData = formData;
                                            this.showPasswordPrompt = true;
                                        } else if(data.success) {
                                            this.showPasswordPrompt = false;
                                            this.confirmPassword = '';
                                            this.pendingFormData = null;
                                            receiptData = data;
                                            receiptImageUrl = '';
                                            showReceipt = true;
                                            generateReceiptImage(data).then(url => receiptImageUrl = url).catch(e => { alert('Error generating receipt: ' + e.message); showReceipt = false; });
                                            document.querySelector('#donationForm').reset();
                                            this.selectedAmount = '';
                                            this.selectedMonth = '';
                                            this.customMonths = [];
                                            this.clearForm();
                                        } else {
                                            alert('Error saving donation: ' + (data.message || 'Unknown error'));
                                        }
                                    })
                                    .catch((err) => {
                                        this.isSubmitting = false;
                                        alert('Network error while saving donation: ' + (err.message || err));
                                    });
                                }
                            }" id="donationForm" x-effect="if(selectedMonth === 'One Time Payment') { planType = ''; } else if(planType === '') { planType = '100/month'; }" @submit.prevent="submitForm($event)">
                                
                                <!-- Password Prompt Modal for duplicate donor names -->
                                <div x-show="showPasswordPrompt" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4" x-transition style="display: none;">
                                    <div class="bg-white rounded-3xl p-4 sm:p-6 sm:p-8 max-w-md w-full shadow-2xl relative" @click.stop>
                                        <div class="w-16 h-16 bg-red-100 text-red-600 rounded-full flex items-center justify-center mx-auto mb-4 border-4 border-white shadow-sm">
                                            <i class="fa-solid fa-lock text-2xl"></i>
                                        </div>
                                        <h3 class="text-2xl font-black text-center text-gray-900 mb-2">Password Required</h3>
                                        <p class="text-center text-gray-500 text-sm mb-6 font-medium">This donor name already exists in your collections. To confirm adding another donation for them, please enter your login password.</p>
                                        
                                        <div class="space-y-4">
                                            <div>
                                                <div class="relative">
                                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                                        <i class="fa-solid fa-key"></i>
                                                    </div>
                                                    <input type="password" x-model="confirmPassword" class="input-field pl-10" placeholder="Enter your login password">
                                                </div>
                                            </div>
                                            
                                            <div class="flex gap-3 pt-2">
                                                <button type="button" @click="showPasswordPrompt = false; confirmPassword = ''; pendingFormData = null;" class="flex-1 px-4 py-3 bg-gray-100 text-gray-700 font-bold rounded-xl hover:bg-gray-200 transition-colors">Cancel</button>
                                                <button type="button" @click="submitForm($event)" class="flex-1 px-4 py-3 bg-indigo text-white font-bold rounded-xl hover:bg-royalblue transition-colors shadow-md">Confirm</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Entry Type Selector (New vs Renew Filter) -->
                                <div class="mb-6 bg-indigo-50/50 p-1.5 rounded-xl border border-indigo-100/50 flex gap-2">
                                    <button type="button" @click="entryType = 'new'; clearForm();" :class="entryType === 'new' ? 'bg-indigo text-white shadow-md' : 'text-indigo hover:bg-indigo-50'" class="flex-1 py-2.5 rounded-lg font-bold text-sm transition-all duration-200 flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-user-plus"></i> New Donor
                                    </button>
                                    <button type="button" @click="entryType = 'renew';" :class="entryType === 'renew' ? 'bg-indigo text-white shadow-md' : 'text-indigo hover:bg-indigo-50'" class="flex-1 py-2.5 rounded-lg font-bold text-sm transition-all duration-200 flex items-center justify-center gap-2">
                                        <i class="fa-solid fa-arrows-spin"></i> Renew (Existing)
                                    </button>
                                </div>

                                <!-- Existing Donor Dropdown Selection -->
                                <div x-show="entryType === 'renew'" x-transition class="mb-6" style="display: none;">
                                    <label class="block text-sm font-bold text-indigo mb-1.5">Select Existing Donor *</label>
                                    <select x-model="selectedDonorIndex" @change="onDonorSelect($event.target.value)" class="input-field bg-white" :required="entryType === 'renew'">
                                        <option value="">-- Select Donor --</option>
                                        <template x-for="(donor, idx) in uniqueDonors" :key="idx">
                                            <option :value="idx" x-text="donor.name + ' (' + donor.phone + ')'"></option>
                                        </template>
                                    </select>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 sm:mb-8">
                                    <!-- Amount -->
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-bold text-indigo mb-0.5">Received Amount (&#8377;) *</label>
                                        <p class="text-xs text-gray-500 mb-2 ml-font font-medium">ലഭിച്ച തുക നൽകുക</p>
                                        <div class="flex flex-wrap gap-2 mb-4">
                                            <button type="button" @click="selectedAmount = '100'" :class="selectedAmount === '100' ? 'bg-indigo text-white shadow-md border-indigo' : 'bg-indigo-50/40 text-indigo border border-indigo-100/40 hover:bg-indigo-50/80'" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all duration-200 border">&#8377;100</button>
                                            <button type="button" @click="selectedAmount = '200'" :class="selectedAmount === '200' ? 'bg-indigo text-white shadow-md border-indigo' : 'bg-indigo-50/40 text-indigo border border-indigo-100/40 hover:bg-indigo-50/80'" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all duration-200 border">&#8377;200</button>
                                            <button type="button" @click="selectedAmount = '313'" :class="selectedAmount === '313' ? 'bg-indigo text-white shadow-md border-indigo' : 'bg-indigo-50/40 text-indigo border border-indigo-100/40 hover:bg-indigo-50/80'" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all duration-200 border">&#8377;313</button>
                                            <button type="button" @click="selectedAmount = 'Custom'" :class="selectedAmount === 'Custom' ? 'bg-indigo text-white shadow-md border-indigo' : 'bg-indigo-50/40 text-indigo border border-indigo-100/40 hover:bg-indigo-50/80'" class="px-5 py-2.5 rounded-xl font-bold text-sm transition-all duration-200 border">Custom</button>
                                        </div>
                                        <div class="relative" x-show="selectedAmount === 'Custom' || selectedAmount === '' || ['100','200','313'].includes(selectedAmount)">
                                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-indigo/60 text-xl font-extrabold">
                                                &#8377;
                                            </div>
                                            <input type="number" name="amount" x-model="selectedAmount === 'Custom' ? '' : selectedAmount" class="input-field pl-12 py-4 text-2xl font-black text-mint" placeholder="0.00" required>
                                        </div>
                                    </div>

                                    <!-- Donor Name -->
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-0.5">Donor Name *</label>
                                        <p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ പൂർണ്ണമായ പേര് നൽകുക</p>
                                        <input type="text" name="donor_name" x-model="donorName" class="input-field" placeholder="Full name of donor" required>
                                    </div>

                                    <!-- Phone -->
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-0.5">Phone Number *</label>
                                        <p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ ഫോൺ നമ്പർ നൽകുക</p>
                                        <input type="tel" name="donor_phone" x-model="donorPhone" class="input-field" placeholder="10-digit number" @input="checkPaidMonths(donorPhone)" required>
                                    </div>

                                    <!-- WhatsApp -->
                                    <div x-data="{ copied: false }">
                                        <div class="flex items-center justify-between mb-1.5 gap-2">
                                            <div>
                                                <label class="block text-sm font-semibold text-gray-700">WhatsApp Number *</label>
                                                <p class="text-xs text-gray-500 ml-font font-medium mt-0.5">രസീത് അയക്കുന്നതിനുള്ള വാട്സാപ്പ് നമ്പർ</p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <button type="button" @click="navigator.clipboard.writeText(donorWhatsapp); copied = true; setTimeout(() => copied = false, 2000)" class="text-[11px] font-bold text-blue-700 bg-blue-50 border border-blue-100/70 px-2.5 py-1 rounded-lg hover:bg-blue-100 transition-colors flex items-center gap-1">
                                                    <i class="fa-regular" :class="copied ? 'fa-check text-green-600' : 'fa-copy'"></i> <span x-text="copied ? 'Copied' : 'Copy'"></span>
                                                </button>
                                                <button type="button" @click="donorWhatsapp = donorPhone" class="text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-100/70 px-2.5 py-1 rounded-lg hover:bg-emerald-100 transition-colors">Same as phone</button>
                                            </div>
                                        </div>
                                        <div class="relative">
                                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-emerald-500">
                                                <i class="fa-brands fa-whatsapp text-lg"></i>
                                            </div>
                                            <input type="tel" name="donor_whatsapp" x-model="donorWhatsapp" class="input-field pl-10 border-green-100 focus:border-green-400 focus:ring-green-400/20" placeholder="For sending receipt" required>
                                        </div>
                                    </div>

                                    <!-- Address -->
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-0.5">Address / Place *</label>
                                        <p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ സ്ഥലം അല്ലെങ്കിൽ വീട്ടുപേര് നൽകുക</p>
                                        <input type="text" name="donor_address" x-model="donorAddress" class="input-field" placeholder="City or Town" required>
                                    </div>

                                    <!-- Month -->
                                    <div>
                                        <div class="flex items-center justify-between mb-0.5">
                                            <label class="block text-sm font-semibold text-gray-700">For Month *</label>
                                            <button type="button" @click="selectedMonth = 'Custom'" x-show="selectedMonth !== 'Custom'" class="text-xs font-bold text-indigo hover:text-white hover:bg-indigo bg-indigo-50 border border-indigo-200 px-3 py-1 rounded-xl transition-all shadow-sm flex items-center gap-1.5">
                                                <i class="fa-solid fa-list-check"></i> Select Multiple Months
                                            </button>
                                        </div>
                                        <p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">ഏത് മാസത്തെ വരിസംഖ്യയാണെന്ന് തിരഞ്ഞെടുക്കുക (ഒന്നിൽ കൂടുതൽ മാസങ്ങൾ ഒന്നിച്ച് പുതുക്കാം)</p>
                                        <input type="hidden" name="donation_month" :value="selectedMonth === 'Custom' ? customMonths.join(', ') : selectedMonth">
                                        <select x-model="selectedMonth" class="input-field bg-white mb-1" :required="selectedMonth !== 'Custom'">
                                            <option value="" disabled>Select Month</option>
                                            <option value="June" x-show="!paidMonths.includes('june')">June</option>
                                            <option value="July" x-show="!paidMonths.includes('july')">July</option>
                                            <option value="August" x-show="!paidMonths.includes('august')">August</option>
                                            <option value="September" x-show="!paidMonths.includes('september')">September</option>
                                            <option value="October" x-show="!paidMonths.includes('october')">October</option>
                                            <option value="November" x-show="!paidMonths.includes('november')">November</option>
                                            <option value="December" x-show="!paidMonths.includes('december')">December</option>
                                            <option value="January" x-show="!paidMonths.includes('january')">January</option>
                                            <option value="February" x-show="!paidMonths.includes('february')">February</option>
                                            <option value="March" x-show="!paidMonths.includes('march')">March</option>
                                            <option value="10 Months">10 Months (Full Plan)</option>
                                            <option value="One Time Payment">One Time Payment</option>
                                            <option value="Custom">Custom / Select Multiple Months</option>
                                        </select>
                                        <p class="text-[11px] text-indigo/80 mb-2 ml-font font-medium"><i class="fa-solid fa-circle-info mr-1"></i> പ്രതിമാസ വരിസംഖ്യാ പ്ലാൻ തിരഞ്ഞെടുക്കാത്തവർക്ക് <span class="font-bold">One Time Payment</span> അല്ലെങ്കിൽ <span class="font-bold">Multiple Months</span> ഓപ്ഷൻ തിരഞ്ഞെടുക്കാം.</p>
                                        
                                        <!-- Custom Multi-Month Selection Box -->
                                        <div x-show="selectedMonth === 'Custom'" x-transition class="mt-3 p-4 bg-indigo-50/50 rounded-2xl border border-indigo-100/70 shadow-sm">
                                            <div class="flex items-center justify-between mb-3 border-b border-indigo-100/50 pb-2">
                                                <span class="text-xs font-bold text-indigo flex items-center gap-1.5">
                                                    <i class="fa-solid fa-square-check text-mint text-sm"></i> വരിക്കാരൻ അടക്കുന്ന മാസങ്ങൾ സെലക്ട് ചെയ്യുക:
                                                </span>
                                                <span class="text-xs font-black text-emerald-700 bg-emerald-100 border border-emerald-200 px-2.5 py-0.5 rounded-full shadow-sm" x-show="customMonths.length > 0" x-text="customMonths.length + ' Months Selected'"></span>
                                            </div>
                                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm">
                                                <template x-for="month in ['June','July','August','September','October','November','December','January','February','March']" :key="month">
                                                    <label class="flex items-center gap-2 rounded-xl px-3 py-2 cursor-pointer select-none transition-all border"
                                                           :class="customMonths.includes(month) ? 'bg-indigo text-white border-indigo shadow-sm font-bold' : 'bg-white border-indigo-100/60 text-gray-700 hover:bg-indigo-50/50'"
                                                           x-show="!paidMonths.includes(month.toLowerCase())">
                                                        <input type="checkbox" x-model="customMonths" :value="month" class="rounded text-indigo focus:ring-indigo/35 accent-indigo w-4 h-4">
                                                        <span x-text="month"></span>
                                                    </label>
                                                </template>
                                            </div>
                                            <p x-show="customMonths.length === 0" class="text-xs text-red-500 font-bold mt-2.5 flex items-center gap-1"><i class="fa-solid fa-circle-exclamation"></i> ഒന്നിൽ കൂടുതൽ മാസങ്ങൾ പുതുക്കാൻ മുകളിലെ ബോക്സുകളിൽ ടിക്ക് ചെയ്യുക.</p>
                                        </div>
                                    </div>

                                    <!-- Date -->
                                    <div>
                                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Date</label>
                                        <input type="date" name="donation_date" class="input-field" value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                    
                                    <!-- Amount Status (New Field) -->
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-bold text-indigo mb-0.5">Amount Status *</label>
                                        <p class="text-xs text-gray-500 mb-2.5 ml-font font-medium">തുക കൈപ്പറ്റിയോ എന്ന് രേഖപ്പെടുത്തുക</p>
                                        <div class="flex flex-wrap gap-4 mb-2">
                                            <label class="flex items-center gap-2 px-5 py-3 rounded-xl font-bold text-sm transition-all duration-200 border cursor-pointer bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100 shadow-sm flex-1 justify-center">
                                                <input type="radio" name="status" value="Received" class="accent-emerald-600 w-5 h-5" checked>
                                                Received (In Hand)
                                            </label>
                                            <label class="flex items-center gap-2 px-5 py-3 rounded-xl font-bold text-sm transition-all duration-200 border cursor-pointer bg-yellow-50 text-yellow-700 border-yellow-200 hover:bg-yellow-100 shadow-sm flex-1 justify-center">
                                                <input type="radio" name="status" value="Pending" class="accent-yellow-600 w-5 h-5">
                                                Amount Pending (Not Given)
                                            </label>
                                        </div>
                                    </div>
                                    
                                    <!-- Monthly Plan (New Field) -->
                                    <div class="md:col-span-2 bg-indigo-50/40 p-5 rounded-2xl border border-indigo-100/50">
                                        <label class="block text-sm font-bold text-indigo mb-1">Donor Month Plan *</label>
                                        <p class="text-xs text-gray-500 mb-3">Record the donor's monthly plan commitment.</p>
                                        <div class="flex flex-col sm:flex-row gap-4">
                                            <select name="month_plan" x-model="planType" class="input-field bg-white w-full sm:w-1/2" :required="selectedMonth !== 'One Time Payment'" :disabled="selectedMonth === 'One Time Payment'">
                                                <option value="" :disabled="selectedMonth !== 'One Time Payment'">No specific plan</option>
                                                <option value="100/month">100/month</option>
                                                <option value="200/month">200/month</option>
                                                <option value="250/month">250/month</option>
                                                <option value="313/month">313/month</option>
                                                <option value="500/month">500/month</option>
                                                <option value="Custom">Custom Amount</option>
                                            </select>
                                            <div class="relative w-full sm:w-1/2" x-show="planType === 'Custom'">
                                                <input type="number" name="custom_month_plan" x-model="customPlanAmount" class="input-field w-full pr-16" placeholder="e.g. 500">
                                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-gray-500 font-semibold text-sm">
                                                    /month
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex justify-end pt-6 border-t border-indigo-50/50">
                                    <button type="submit" :disabled="isSubmitting" class="btn-primary text-lg px-8 py-3 flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                        <span x-show="!isSubmitting">Generate Receipt <i class="fa-solid fa-wand-magic-sparkles"></i></span>
                                        <span x-show="isSubmitting" style="display: none;">Saving... <i class="fa-solid fa-circle-notch fa-spin"></i></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- MY COLLECTIONS TAB -->
                <div x-show="currentTab === 'history'" x-transition style="display: none;">
                    <div class="bg-white rounded-2xl shadow-xl border border-indigo-100/40 overflow-hidden glass-card">
                        <div class="p-4 sm:p-6 border-b border-indigo-50/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div>
                                <h2 class="text-2xl font-extrabold text-indigo">My Collections</h2>
                                <p class="text-sm text-gray-500 mt-1">All donation receipts collected by you.</p>
                            </div>
                            <?php if(!$is_admin_view): ?>
                            <button @click="currentTab = 'add'" class="btn-primary text-sm px-5 py-2.5 rounded-xl flex items-center justify-center gap-2 self-start sm:self-auto shadow-md">
                                <i class="fa-solid fa-circle-plus"></i> Add Donation
                            </button>
                            <?php endif; ?>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse whitespace-nowrap min-w-[500px]">
                                <thead>
                                    <tr class="bg-indigo-50/50 text-indigo text-xs uppercase tracking-wider font-bold">
                                        <th class="py-4 px-6 rounded-l-xl">Last Receipt</th>
                                        <th class="py-4 px-6">Donor</th>
                                        <th class="py-4 px-6">Status</th>
                                        <th class="py-4 px-6">Month</th>
                                        <th class="py-4 px-6">Amount</th>
                                        <th class="py-4 px-6 rounded-r-xl text-right">Action / Date</th>
                                    </tr>
                                </thead>
                                <tbody class="text-sm divide-y divide-indigo-50/30">
                                    <?php
                                     // Preserved distinct donation records
                                     $history_query = $conn->query("
                                           SELECT d.*, 
                                                  (SELECT SUM(amount) FROM donations d2 WHERE d2.donor_name = d.donor_name AND d2.receiver_id = d.receiver_id AND d2.status = 'Received') as donor_total_paid 
                                           FROM donations d 
                                           WHERE d.receiver_id = $receiver_id 
                                           ORDER BY d.created_at DESC
                                     ");
                                     if($history_query && $history_query->num_rows > 0):
                                         $grouped_collections = [];
                                         while($row = $history_query->fetch_assoc()) {
                                             $dkey = strtolower(trim($row['donor_name']));
                                             if (!isset($grouped_collections[$dkey])) {
                                                 $grouped_collections[$dkey] = $row;
                                             } else {
                                                 $grouped_collections[$dkey]['amount'] += (float)$row['amount'];
                                                 $grouped_collections[$dkey]['donation_month'] = combine_months_renew($grouped_collections[$dkey]['donation_month'], $row['donation_month']);
                                             }
                                         }
                                         foreach($grouped_collections as $h):
                                     ?>
                                    <tr class="hover:bg-indigo-50/20 transition-colors duration-150">
                                        <td class="py-4 px-6 font-black text-indigo cursor-pointer" @click='openReceiptPreview(<?php echo htmlspecialchars(json_encode($h), ENT_QUOTES, 'UTF-8'); ?>)'><?php echo htmlspecialchars($h['receipt_no']); ?></td>
                                        <td class="py-4 px-6">
                                            <div class="font-extrabold text-gray-800 flex items-center gap-2">
                                                <?php echo htmlspecialchars($h['donor_name']); ?>
                                                <?php 
                                                    $is_10_months = false;
                                                    $plan_str = $h['month_plan'] ?? '';
                                                    $plan_val = (float) str_replace('/month', '', $plan_str);
                                                    
                                                    if ($plan_val > 0) {
                                                        if (isset($h['donor_total_paid']) && $h['donor_total_paid'] >= ($plan_val * 10)) {
                                                            $is_10_months = true;
                                                        }
                                                    } else {
                                                        $m_str = $h['donation_month'] ?? '';
                                                        if (strpos($m_str, '10 Months') !== false) {
                                                            $is_10_months = true;
                                                        } else {
                                                            $m_arr = array_filter(array_map('trim', explode(',', $m_str)), function($m) {
                                                                return !in_array($m, ['', 'Custom Selection', 'One Time Payment', '10 Months']);
                                                            });
                                                            if (count(array_unique($m_arr)) >= 10) {
                                                                $is_10_months = true;
                                                            }
                                                        }
                                                    }
                                                    if ($is_10_months): 
                                                ?>
                                                    <span class="inline-flex items-center gap-1 bg-yellow-100 text-yellow-800 text-[10px] px-2 py-0.5 rounded-full font-bold border border-yellow-200" title="10 Months Fully Paid">
                                                        <i class="fa-solid fa-star"></i> 10 Months
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-gray-400 mt-0.5 flex items-center gap-1.5">
                                                <i class="fa-brands fa-whatsapp text-emerald-500"></i>
                                                <span><?php echo htmlspecialchars($h['donor_whatsapp']); ?></span>
                                            </div>
                                        </td>
                                        <td class="py-4 px-6">
                                            <?php if($h['status'] == 'Received'): ?>
                                                <span class="px-2 py-1 bg-emerald-100 text-emerald-700 text-xs font-bold rounded">Received</span>
                                            <?php else: ?>
                                                <span class="px-2 py-1 bg-yellow-100 text-yellow-700 text-xs font-bold rounded">Not Received</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6">
                                            <span class="px-3 py-1 rounded-full bg-indigo-50 text-indigo text-xs font-bold border border-indigo-100/50">
                                                <?php echo htmlspecialchars($h['donation_month']); ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 font-black text-mint text-base">&#8377;<?php echo number_format($h['amount'], 2); ?></td>
                                        <td class="py-4 px-6 text-right">
                                            <div class="flex flex-col items-end gap-2">
                                                <div class="flex items-center gap-2">
                                                    <button @click='openReceiptPreview(<?php echo htmlspecialchars(json_encode($h), ENT_QUOTES, 'UTF-8'); ?>)' class="text-xs bg-indigo-50 hover:bg-indigo hover:text-white text-indigo px-3 py-1.5 rounded border border-indigo-100/50 font-bold transition-all shadow-sm" title="View Receipt">View</button>
                                                    <?php if(!$is_admin_view || $is_admin_view): ?>
                                                    <button @click='openEditModal(<?php echo htmlspecialchars(json_encode($h), ENT_QUOTES, 'UTF-8'); ?>)' class="text-xs bg-coral/10 hover:bg-coral hover:text-white text-coral px-3 py-1.5 rounded border border-coral/30 font-bold transition-all shadow-sm" title="Edit Donation"><i class="fa-solid fa-pen"></i></button>
                                                    <?php if($is_admin_view || (isset($_SESSION['receiver_class']) && $_SESSION['receiver_class'] === 'DEV')): ?>
                                                    <button @click='deleteDonation(<?php echo $h["id"]; ?>)' class="text-xs bg-red-50 hover:bg-red-500 hover:text-white text-red-500 px-3 py-1.5 rounded border border-red-200 font-bold transition-all shadow-sm" title="Delete Donation"><i class="fa-solid fa-trash-can"></i></button>
                                                    <?php endif; ?>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="text-gray-500 font-medium text-xs"><?php echo date('M d, Y, h:i A', strtotime($h['created_at'])); ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="6" class="py-16 text-center text-gray-500">
                                            <div class="w-16 h-16 mx-auto rounded-full bg-indigo-50 flex items-center justify-center text-indigo mb-4 border border-indigo-100/30">
                                                <i class="fa-solid fa-receipt text-2xl"></i>
                                            </div>
                                            <p class="font-extrabold text-gray-400 text-lg">No collections yet.</p>
                                            <p class="text-xs text-gray-400 mt-1">Start collecting by adding a donation!</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- LEADERBOARD TAB -->
                <div x-show="currentTab === 'leaderboard'" x-transition style="display: none;">
                    <div class="grid lg:grid-cols-2 gap-8">
                        <!-- Left card: Leading Collectors -->
                        <div class="relative overflow-hidden rounded-2xl bg-gradient-primary p-4 sm:p-6 text-white shadow-xl animate-pulse-subtle">
                            <div class="absolute -right-6 -bottom-6 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>
                            <div class="flex items-center justify-between mb-6">
                                <div>
                                    <p class="text-[11px] uppercase tracking-[0.2em] text-cream font-bold opacity-90">Top 5 Students</p>
                                    <h2 class="text-2xl font-black mt-1">Leading Collectors</h2>
                                </div>
                                <div class="w-12 h-12 rounded-full bg-white/10 flex items-center justify-center border border-white/20 shadow-inner">
                                    <i class="fa-solid fa-trophy text-peach text-2xl"></i>
                                </div>
                            </div>
                            <div class="space-y-4">
                                <?php foreach($top_students as $i => $student): ?>
                                <div class="flex items-center gap-4 rounded-xl bg-white/10 border border-white/10 px-4 py-3.5 backdrop-blur transition-all duration-200 hover:bg-white/15">
                                    <div class="w-9 h-9 rounded-full bg-white text-indigo flex items-center justify-center font-black shrink-0 shadow-md">#<?php echo $i + 1; ?></div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold truncate text-cream"><?php echo htmlspecialchars($student['name']); ?></p>
                                        <p class="text-xs text-indigo-100 opacity-80 truncate"><?php echo htmlspecialchars($student['class_name']); ?> · <?php echo (int)$student['donors']; ?> donors</p>
                                    </div>
                                    <div class="font-extrabold text-white whitespace-nowrap shrink-0 ml-1">&#8377;<?php echo number_format($student['total'], 0); ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Right card: Class Leaders -->
                        <div class="relative overflow-hidden rounded-2xl bg-white p-4 sm:p-6 shadow-xl border border-indigo-100/50 glass-card">
                            <div class="flex items-center justify-between mb-6">
                                <div>
                                    <p class="text-[11px] uppercase tracking-[0.2em] text-indigo font-bold opacity-80">Top 5 Classes</p>
                                    <h2 class="text-2xl font-extrabold text-indigo mt-1">Class Leaders</h2>
                                </div>
                                <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo flex items-center justify-center border border-indigo-100/40 shadow-inner">
                                    <i class="fa-solid fa-ranking-star text-xl"></i>
                                </div>
                            </div>
                            <div class="space-y-4">
                                <?php foreach($top_classes as $i => $class): ?>
                                <div class="flex items-center gap-4 rounded-xl bg-indigo-50/40 border border-indigo-100/30 px-4 py-3.5 transition-all duration-200 hover:bg-indigo-50/80">
                                    <div class="w-9 h-9 rounded-full bg-indigo text-white flex items-center justify-center font-bold shadow-md shrink-0">#<?php echo $i + 1; ?></div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-indigo truncate"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                        <p class="text-xs text-gray-500 truncate"><?php echo (int)$class['receivers']; ?> receivers · <?php echo (int)$class['donors']; ?> donors</p>
                                    </div>
                                    <div class="font-extrabold text-indigo whitespace-nowrap shrink-0 ml-1">&#8377;<?php echo number_format($class['total'], 0); ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- MESSAGES TAB -->
                <div x-show="currentTab === 'messages'" x-transition style="display: none;" 
                     x-data="{
                        chatHistory: [],
                        msgText: '',
                        loadChat() {
                            fetch('api_get_chat.php')
                                .then(res => res.json())
                                .then(data => { if(data.success) { this.chatHistory = data.data; this.scrollToBottom(); } });
                        },
                        sendMessage() {
                            if(!this.msgText.trim()) return;
                            const fd = new FormData();
                            fd.append('message', this.msgText);
                            fetch('api_send_chat.php', { method: 'POST', body: fd })
                                .then(res => res.json())
                                .then(data => {
                                    if(data.success) {
                                        this.msgText = '';
                                        this.loadChat();
                                    }
                                });
                        },
                        scrollToBottom() {
                            setTimeout(() => {
                                const box = document.getElementById('receiverChatBox');
                                if(box) box.scrollTop = box.scrollHeight;
                            }, 100);
                        }
                     }" x-init="
                        loadChat();
                        setInterval(() => { if(currentTab === 'messages') loadChat(); }, 5000);
                     ">
                    <div class="max-w-4xl mx-auto bg-[url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png')] bg-cover bg-center rounded-3xl shadow-xl border border-indigo-100 flex flex-col h-[calc(100vh-140px)] min-h-[500px] overflow-hidden" style="background-color: #efeae2;">
                        
                        <!-- Chat Header -->
                        <div class="bg-indigo text-white p-4 flex items-center gap-3 shrink-0 shadow-md z-10">
                            <div class="w-12 h-12 rounded-full bg-white text-indigo flex items-center justify-center font-bold shadow-inner">
                                <i class="fa-solid fa-headset text-xl"></i>
                            </div>
                            <div>
                                <h3 class="font-bold tracking-wide">Admin Helpdesk</h3>
                                <p class="text-indigo-200 text-xs">Always here to help you</p>
                            </div>
                        </div>

                        <!-- Messages Area -->
                        <div id="receiverChatBox" class="flex-1 overflow-y-auto p-4 space-y-3">
                            <div class="flex justify-center mb-4">
                                <div class="bg-yellow-100 text-yellow-800 text-xs px-4 py-1.5 rounded-full shadow-sm">
                                    Send your doubts or queries to the Admin here.
                                </div>
                            </div>
                            <template x-for="msg in chatHistory" :key="msg.id">
                                <div :class="msg.sender_type === 'receiver' ? 'justify-end' : 'justify-start'" class="flex">
                                    <div :class="msg.sender_type === 'receiver' ? 'bg-[#d9fdd3] text-gray-900 rounded-tl-lg rounded-bl-lg rounded-br-lg' : 'bg-white text-gray-900 rounded-tr-lg rounded-br-lg rounded-bl-lg'" class="max-w-[80%] px-4 py-2 shadow-sm relative group">
                                        <p class="text-sm whitespace-pre-wrap" x-text="msg.message"></p>
                                        <span class="text-[10px] text-gray-500 flex justify-end mt-1 gap-1 items-center">
                                            <span x-text="new Date(msg.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})"></span>
                                            <i x-show="msg.sender_type === 'receiver'" class="fa-solid fa-check-double" :class="msg.is_read == 1 ? 'text-blue-500' : 'text-gray-400'"></i>
                                        </span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Input Area -->
                        <div class="bg-gray-100 p-3 flex items-end gap-2 border-t border-gray-200">
                            <textarea x-model="msgText" @keydown.enter.prevent="sendMessage()" placeholder="Type your message..." class="flex-1 resize-none overflow-hidden bg-white text-gray-900 rounded-xl px-4 py-3 outline-none focus:ring-2 focus:ring-indigo shadow-sm" rows="1"></textarea>
                            <button @click="sendMessage()" class="w-12 h-12 rounded-full bg-[#00a884] hover:bg-[#008f6f] text-white flex items-center justify-center transition-colors shadow-md shrink-0">
                                <i class="fa-solid fa-paper-plane"></i>
                            </button>
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

    <!-- Receipt Modal Preview (Simplified as requested) -->
    <div x-show="showReceipt" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;" x-cloak>
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div x-show="showReceipt" @click="showReceipt = false; currentTab = 'dashboard'; location.reload();" class="fixed inset-0 transition-opacity bg-gray-950 bg-opacity-80 backdrop-blur-md"></div>

            <div x-show="showReceipt" class="inline-block w-full max-w-[90%] sm:max-w-lg mx-auto p-4 sm:p-6 my-4 sm:my-8 overflow-hidden text-left align-middle transition-all transform bg-white shadow-2xl rounded-2xl relative z-10 border border-indigo-100/50 glass-card">
                
                <div class="flex justify-between items-center mb-5 border-b border-indigo-50/50 pb-4">
                    <div class="flex items-center gap-2 text-indigo">
                        <i class="fa-solid fa-circle-check text-mint text-xl animate-bounce-subtle"></i>
                        <h3 class="text-lg font-black tracking-wide">Receipt Generated!</h3>
                    </div>
                    <button @click="showReceipt = false; currentTab = 'dashboard'; location.reload();" class="text-gray-400 hover:text-indigo focus:outline-none transition-colors">
                        <i class="fa-solid fa-circle-xmark text-2xl"></i>
                    </button>
                </div>

                <!-- Actual Receipt Design -->
                <div id="receipt-capture" class="bg-indigo-50/20 rounded-2xl overflow-hidden shadow-inner mb-6 border border-indigo-100/40 relative">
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
                        <div><span class="font-bold text-indigo">Receipt:</span> <span x-text="receiptData.receipt_no || '-'"></span></div>
                        <div><span class="font-bold text-indigo">Amount:</span> &#8377; <span x-text="parseFloat(receiptData.amount || 0)"></span></div>
                        <div><span class="font-bold text-indigo">Donor:</span> <span x-text="receiptData.donor_name || '-'"></span></div>
                        <div><span class="font-bold text-indigo">Date:</span> <span x-text="receiptData.donation_date || '-'"></span></div>
                        <div class="sm:col-span-2 flex justify-between items-center">
                            <div><span class="font-bold text-indigo">WhatsApp:</span> <span x-text="receiptData.donor_whatsapp || receiptData.donor_phone || '-'"></span></div>
                            <button x-show="receiptData.donor_whatsapp || receiptData.donor_phone" @click="navigator.clipboard.writeText(receiptData.donor_whatsapp || receiptData.donor_phone); waCopied = true; setTimeout(() => waCopied = false, 2000)" class="text-[11px] font-bold text-blue-700 bg-blue-100 border border-blue-200 px-2 py-1 rounded hover:bg-blue-200 transition-colors flex items-center gap-1">
                                <i class="fa-regular" :class="waCopied ? 'fa-check text-green-600' : 'fa-copy'"></i> <span x-text="waCopied ? 'Copied' : 'Copy'"></span>
                            </button>
                        </div>
                        <div class="sm:col-span-2"><span class="font-bold text-indigo">Campaigner:</span> <span x-text="receiptCampaignerDetails(receiptData)"></span></div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                    <button @click="shareReceiptPoster(receiptData)" class="bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-500 hover:to-teal-400 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md hover:shadow-emerald-500/20 flex items-center justify-center gap-2 border border-emerald-500/20">
                        <i class="fa-brands fa-whatsapp text-2xl"></i> Send Poster
                    </button>
                    <button @click="downloadReceiptPdf(receiptData)" class="bg-gradient-primary hover:opacity-90 text-white font-black py-4 px-4 rounded-xl transition-all shadow-md hover:shadow-indigo-500/20 flex items-center justify-center gap-2 border border-indigo-600/20">
                        <i class="fa-solid fa-download text-lg"></i> Download PDF
                    </button>
                </div>            </div>
                </div>            </div>
        </div>
    </div>

    <script src="assets/js/receipt_generator.js?v=<?php echo time(); ?>"></script>
    <script>
        const receiverName = <?php echo json_encode($receiver_name); ?>;
        const receiverClass = <?php echo json_encode($receiver_class); ?>;
        const receiverReg = <?php echo json_encode($receiver_reg); ?>;
        const totalCollected = <?php echo json_encode(number_format($total_collected, 2)); ?>;
        const totalDonors = <?php echo json_encode((int) $total_donors); ?>;
        const receiptTemplateUrl = <?php echo json_encode(file_exists('uploads/receipt_template.jpg') ? 'uploads/receipt_template.jpg' : 'mahabha-receipt-template.jpg'); ?>;
        const receiptTextSettings = <?php echo json_encode($receipt_settings); ?>;

        function handleSaveSuccess(data) {
            const state = Alpine.$data(document.body);
            state.isSubmitting = false;
            state.donationSuccess = true;
            state.receiptImageUrl = '';
            state.showReceipt = true;
            generateReceiptImage(data).then(url => {
                state.receiptImageUrl = url;
                // Automatically share receipt to the given WhatsApp number
                setTimeout(() => {
                    shareReceiptPoster(data);
                }, 500);
            });
        }


        function openReceiptPreview(data) {
            if (!data || !data.receipt_no) {
                alert('Receipt details are not ready.');
                return;
            }

            const state = Alpine.$data(document.body);
            state.receiptData = data;
            state.receiptImageUrl = '';
            state.showReceipt = true;
            generateReceiptImage(data).then(url => state.receiptImageUrl = url);
        }

        function shareProgressOnWhatsApp() {
            const message = [
                'AL MAHABAH Donation Program',
                `${receiverName} (${receiverClass}, ID: ${receiverReg}) has collected \u20B9 ${totalCollected} from ${totalDonors} donor(s).`,
                'Please support this good cause.'
            ].join('\n');
            openWhatsApp('', message);
        }


        // Edit Modal Functions
        function openEditModal(donation) {
            const state = Alpine.$data(document.body);
            let planType = '';
            let customPlan = '';
            let existingPlan = donation.month_plan || '';
            const standardPlans = ['100/month', '200/month', '250/month', '313/month', '500/month'];
            
            if (existingPlan === '') {
                planType = '';
            } else if (standardPlans.includes(existingPlan)) {
                planType = existingPlan;
            } else {
                planType = 'Custom';
                customPlan = existingPlan.replace('/month', '').trim();
            }

            let donationMonth = donation.donation_month || '';
            let isCustomMonth = !['', 'June', '10 Months', 'One Time Payment'].includes(donationMonth);

            state.editData = {
                donation_id: donation.id,
                donor_name: donation.donor_name,
                donor_phone: donation.donor_phone,
                donor_whatsapp: donation.donor_whatsapp,
                donor_address: donation.donor_address,
                status: donation.status,
                donation_month_select: isCustomMonth ? 'Custom' : donationMonth,
                customMonths: isCustomMonth && donationMonth ? donationMonth.split(', ') : [],
                month_plan: planType,
                custom_month_plan: customPlan
            };
            state.showEditModal = true;
        }

        function submitEditDonation(event) {
            const formData = new FormData(event.target);
            fetch('api_edit_donation.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Donation updated successfully');
                    window.location.reload();
                } else {
                    alert('Error updating donation: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating the donation.');
            });
        }

        function deleteDonation(id) {
            if(!confirm('Are you sure you want to permanently delete this donation?')) return;
            
            fetch('api_delete_donation.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ donation_id: id })
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    alert('Donation deleted successfully');
                    window.location.reload();
                } else {
                    alert('Error deleting donation: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while deleting the donation.');
            });
        }
    </script>
    
    <!-- Edit Donation Modal -->
    <div x-show="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm" x-cloak style="display: none;">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-[90%] sm:max-w-lg mx-auto overflow-hidden flex flex-col" @click.away="showEditModal = false">
            <div class="bg-indigo p-5 text-white flex justify-between items-center shrink-0">
                <h3 class="text-xl font-bold">Edit Donation</h3>
                <button @click="showEditModal = false" class="text-white/80 hover:text-white transition-colors">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
            <div class="p-4 sm:p-6 overflow-y-auto max-h-[75vh]">
                <form @submit.prevent="submitEditDonation">
                    <input type="hidden" name="donation_id" x-model="editData.donation_id">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Donor Name *</label>
                            <input type="text" name="donor_name" x-model="editData.donor_name" class="input-field" required>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Phone Number</label>
                            <input type="tel" name="donor_phone" x-model="editData.donor_phone" class="input-field">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">WhatsApp Number *</label>
                            <input type="tel" name="donor_whatsapp" x-model="editData.donor_whatsapp" class="input-field" required>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Address / Place</label>
                            <input type="text" name="donor_address" x-model="editData.donor_address" class="input-field">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Status *</label>
                            <select name="status" x-model="editData.status" class="input-field" required>
                                <option value="Pending">Amount Pending (Not Given)</option>
                                <option value="Received">Received (In Hand)</option>
                            </select>
                            <p class="text-xs text-gray-500 mt-1">If "Received", the amount will be added to total collections.</p>
                        </div>
                        <?php if($is_admin_view): ?>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Amount (Admin Only) *</label>
                            <input type="number" step="0.01" name="amount" x-model="editData.amount" class="input-field bg-yellow-50/50 focus:border-yellow-400 focus:ring-yellow-200" required>
                            <p class="text-[11px] text-yellow-600 mt-1 font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Modifying the amount will recalculate overall totals.</p>
                        </div>
                        <?php endif; ?>
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-1">For Month</label>
                            <input type="hidden" name="donation_month" :value="editData.donation_month_select === 'Custom' ? editData.customMonths.join(', ') : editData.donation_month_select">
                            <select x-model="editData.donation_month_select" class="input-field bg-white w-full mb-3">
                                <option value="">Select Month / Option</option>
                                <option value="June">June</option>
                                <option value="July">July</option>
                                <option value="August">August</option>
                                <option value="September">September</option>
                                <option value="October">October</option>
                                <option value="November">November</option>
                                <option value="December">December</option>
                                <option value="January">January</option>
                                <option value="February">February</option>
                                <option value="March">March</option>
                                <option value="10 Months">10 Months</option>
                                <option value="One Time Payment">One Time Payment</option>
                                <option value="Custom">Custom Selection</option>
                            </select>

                            <div x-show="editData.donation_month_select === 'Custom'" x-transition class="grid grid-cols-2 sm:grid-cols-3 gap-2 mb-4 text-sm">
                                <template x-for="month in ['January','February','March','June','July','August','September','October','November','December']" :key="month">
                                    <label class="flex items-center gap-2 bg-indigo-50/30 border border-indigo-100/30 rounded-xl px-3 py-2 cursor-pointer select-none hover:bg-indigo-50/60 transition-colors">
                                        <input type="checkbox" x-model="editData.customMonths" :value="month" class="rounded text-indigo focus:ring-indigo/35 accent-indigo">
                                        <span class="font-medium text-gray-700" x-text="month"></span>
                                    </label>
                                </template>
                            </div>
                            
                            <label class="block text-sm font-semibold text-gray-700 mb-1">Donor Month Plan</label>
                            <div class="flex flex-col sm:flex-row gap-4">
                                <select name="month_plan" x-model="editData.month_plan" class="input-field bg-white w-full sm:w-1/2">
                                    <option value="">No specific plan</option>
                                    <option value="100/month">100/month</option>
                                    <option value="200/month">200/month</option>
                                    <option value="250/month">250/month</option>
                                    <option value="313/month">313/month</option>
                                    <option value="500/month">500/month</option>
                                    <option value="Custom">Custom Amount</option>
                                </select>
                                <div class="relative w-full sm:w-1/2" x-show="editData.month_plan === 'Custom'">
                                    <input type="number" name="custom_month_plan" x-model="editData.custom_month_plan" class="input-field w-full pr-16" placeholder="e.g. 500">
                                    <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-gray-500 font-semibold text-sm">
                                        /month
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-6 flex justify-end gap-3 pt-4 border-t border-gray-100">
                        <button type="button" @click="showEditModal = false" class="px-5 py-2.5 rounded-xl font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 transition-colors">Cancel</button>
                        <button type="submit" class="px-5 py-2.5 rounded-xl font-bold text-white bg-indigo hover:bg-royalblue transition-colors">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>





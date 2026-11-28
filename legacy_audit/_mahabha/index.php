<?php
require_once 'config.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$fonts_res = $conn->query("SELECT DISTINCT font_family, font_weight, file_path FROM uploaded_fonts");
if ($fonts_res) {
    while ($f = $fonts_res->fetch_assoc()) {
        $uploaded_fonts[] = $f;
    }
}
// Landing Page Statistics & Leaderboards (Cached with 60s TTL)
$landing_data = function_exists('mahabha_cache_get') ? mahabha_cache_get('landing_page_data') : null;

if ($landing_data !== null) {
    $home_top_students = $landing_data['home_top_students'];
    $today_top_students = $landing_data['today_top_students'];
    $home_top_expected = $landing_data['home_top_expected'];
    $home_top_classes = $landing_data['home_top_classes'];
    $today_top_classes = $landing_data['today_top_classes'];
    $muthawwal_standings = $landing_data['muthawwal_standings'];
} else {
    $home_top_students = [];
    $home_top_students_query = $conn->query("
        SELECT r.name, r.class_name, COALESCE(SUM(d.amount), 0) as total, COUNT(d.id) as donors
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received'
        GROUP BY r.id
        ORDER BY total DESC, donors DESC, r.name
        LIMIT 5
    ");
    if ($home_top_students_query) {
        while($row = $home_top_students_query->fetch_assoc()) {
            $home_top_students[] = $row;
        }
    }

    $today_top_students = [];
    $today_top_students_query = $conn->query("
        SELECT r.name, r.class_name, SUM(d.amount) as total, COUNT(d.id) as donors
        FROM receivers r
        JOIN donations d ON r.id = d.receiver_id
        WHERE d.status = 'Received' AND d.created_at >= CURDATE() AND d.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
        GROUP BY r.id
        ORDER BY total DESC, donors DESC, r.name
        LIMIT 5
    ");
    if ($today_top_students_query) {
        while($row = $today_top_students_query->fetch_assoc()) {
            $today_top_students[] = $row;
        }
    }

    $home_top_expected = [];
    $home_top_expected_query = $conn->query("
        SELECT r.name, r.class_name, COALESCE(SUM(d.amount), 0) as total, COUNT(d.id) as donors
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id AND d.status IN ('Received', 'Pending')
        GROUP BY r.id
        ORDER BY total DESC, donors DESC, r.name
        LIMIT 5
    ");
    if ($home_top_expected_query) {
        while($row = $home_top_expected_query->fetch_assoc()) {
            $home_top_expected[] = $row;
        }
    }

    $home_top_classes = [];
    $home_top_classes_query = $conn->query("
        SELECT r.class_name, COALESCE(SUM(d.amount), 0) as total, COUNT(d.id) as donors
        FROM receivers r
        LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received'
        GROUP BY r.class_name
        ORDER BY total DESC, donors DESC, r.class_name
    ");
    if ($home_top_classes_query) {
        while($row = $home_top_classes_query->fetch_assoc()) {
            $home_top_classes[] = $row;
        }
    }

    $today_top_classes = [];
    $today_top_classes_query = $conn->query("
        SELECT r.class_name, SUM(d.amount) as total, COUNT(d.id) as donors 
        FROM receivers r 
        JOIN donations d ON r.id = d.receiver_id 
        WHERE d.status = 'Received' AND d.created_at >= CURDATE() AND d.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
        GROUP BY r.class_name 
        ORDER BY total DESC 
        LIMIT 5
    ");
    if($today_top_classes_query) {
        while($row = $today_top_classes_query->fetch_assoc()) {
            $today_top_classes[] = $row;
        }
    }

    $muthawwal1_classes = "'UT3', 'UH3', 'S3', 'ID3', 'NF3', 'L3'";
    $muthawwal1_res = $conn->query("SELECT COALESCE(SUM(d.amount), 0) as total, COUNT(d.id) as donors FROM donations d JOIN receivers r ON d.receiver_id = r.id WHERE r.class_name IN ($muthawwal1_classes) AND d.status = 'Received'");
    $m1 = $muthawwal1_res ? $muthawwal1_res->fetch_assoc() : [];

    $muthawwal2_classes = "'UT4', 'UH4', 'S4', 'ID4', 'NF4', 'L4'";
    $muthawwal2_res = $conn->query("SELECT COALESCE(SUM(d.amount), 0) as total, COUNT(d.id) as donors FROM donations d JOIN receivers r ON d.receiver_id = r.id WHERE r.class_name IN ($muthawwal2_classes) AND d.status = 'Received'");
    $m2 = $muthawwal2_res ? $muthawwal2_res->fetch_assoc() : [];

    $muthawwal_standings = [
        ['class_name' => 'Kulliyyah Salisa', 'total' => $m1['total'] ?? 0, 'donors' => $m1['donors'] ?? 0],
        ['class_name' => 'Kulliyyah Rabiah', 'total' => $m2['total'] ?? 0, 'donors' => $m2['donors'] ?? 0]
    ];
    usort($muthawwal_standings, function($a, $b) { return $b['total'] <=> $a['total']; });

    if (function_exists('mahabha_cache_set')) {
        mahabha_cache_set('landing_page_data', [
            'home_top_students' => $home_top_students,
            'today_top_students' => $today_top_students,
            'home_top_expected' => $home_top_expected,
            'home_top_classes' => $home_top_classes,
            'today_top_classes' => $today_top_classes,
            'muthawwal_standings' => $muthawwal_standings
        ], 60);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AL MAHABAH Donation Program</title>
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
    <link rel="stylesheet" href="styles.css?v=2.5">
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="islamic-pattern-bg min-h-screen antialiased">
    <nav x-data="{ open: false }" class="fixed w-full z-50 glass-nav transition-all duration-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-white rounded-full flex items-center justify-center shadow-lg overflow-hidden border border-gray-150 p-1">
                        <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                    </div>
                    <div class="flex flex-col">
                        <h1 class="text-xl font-extrabold text-darkblue leading-tight flex items-center gap-2">
                            MAHABAH
                        </h1>
                        <p class="text-[8px] font-bold text-gray-500 tracking-widest mt-0.5 uppercase hidden sm:block">Connecting Hearts Spreading Smiles</p>
                    </div>
                </div>
                
                <div class="hidden md:flex items-center space-x-8">
                    <div class="flex items-center gap-4 border-l pl-8 border-gray-200">
                        <a href="guide.php" class="text-darkblue font-semibold hover:text-royalblue transition">Guide</a>
                        <a href="login.php?role=receiver" class="text-darkblue font-semibold hover:text-royalblue transition">Student Login</a>
                        <a href="login.php?role=admin" class="btn-primary flex items-center gap-2">
                            <i class="fa-solid fa-user-shield"></i> Admin
                        </a>
                    </div>
                </div>

                <!-- Mobile menu button -->
                <div class="md:hidden flex items-center">
                    <button @click="open = !open" class="text-gray-600 hover:text-darkblue focus:outline-none">
                        <i class="fa-solid fa-bars text-2xl" x-show="!open"></i>
                        <i class="fa-solid fa-xmark text-2xl" x-show="open" x-cloak></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div x-show="open" class="md:hidden glass-nav border-t border-gray-100" x-cloak>
            <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3">
                <div class="border-t border-gray-200 pt-4 pb-2">
                    <a href="guide.php" class="block px-3 py-2 text-base font-medium text-darkblue hover:bg-gray-50 rounded-md">Guide</a>
                    <a href="login.php?role=receiver" class="block px-3 py-2 text-base font-medium text-darkblue hover:bg-gray-50 rounded-md">Student Login</a>
                    <a href="login.php?role=admin" class="block px-3 py-2 mt-2 text-base font-medium bg-darkblue text-white rounded-md text-center">Admin Login</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Web Banner Slider -->
    <section class="pt-24 px-4 bg-white/70" x-data="{ activeBanner: 0, banners: ['uploads/web-banner-1.jpeg', 'uploads/web-banner-2.jpeg', 'uploads/web-banner-3.jpeg'], init() { setInterval(() => { this.activeBanner = (this.activeBanner + 1) % this.banners.length }, 3500) } }">
        <div class="max-w-7xl mx-auto">
            <div class="relative overflow-hidden rounded-2xl border border-indigo-100 shadow-xl bg-indigo-50 aspect-[16/9]">
                <template x-for="(banner, index) in banners" :key="banner">
                    <img :src="banner" alt="AL MAHABAH web banner" class="absolute inset-0 w-full h-full object-cover transition-opacity duration-700" :class="activeBanner === index ? 'opacity-100' : 'opacity-0'">
                </template>
                <div class="absolute bottom-3 left-0 right-0 flex justify-center gap-2">
                    <template x-for="(banner, index) in banners" :key="index">
                        <button type="button" @click="activeBanner = index" class="w-2.5 h-2.5 rounded-full border border-white/70 transition" :class="activeBanner === index ? 'bg-white scale-110' : 'bg-white/40'"></button>
                    </template>
                </div>
            </div>
        </div>
    </section>

    <!-- Hero Section -->
    <div class="pt-16 pb-20 lg:pt-24 lg:pb-32 px-4 relative overflow-hidden">
        <!-- Decorative blobs -->
        <div class="absolute top-0 -left-4 w-72 h-72 bg-magenta rounded-full mix-blend-multiply filter blur-3xl opacity-20 animate-blob"></div>
        <div class="absolute top-0 -right-4 w-72 h-72 bg-sky rounded-full mix-blend-multiply filter blur-3xl opacity-20 animate-blob animation-delay-2000"></div>
        <div class="absolute -bottom-8 left-20 w-72 h-72 bg-coral rounded-full mix-blend-multiply filter blur-3xl opacity-20 animate-blob animation-delay-4000"></div>
        
        <div class="max-w-7xl mx-auto relative z-10 text-center">
            <div class="inline-block mb-4 px-4 py-1.5 rounded-full bg-blue-50 border border-blue-100 text-indigo font-semibold text-sm">
                <i class="fa-solid fa-star-crescent mr-2"></i> Managed by Ihyaussunna
            </div>
            <h1 class="text-5xl md:text-7xl font-extrabold text-gray-900 tracking-tight mb-4">
                <div class="inline-flex items-center justify-center gap-3">
                    <span class="gradient-text">MAHABAH</span>
                    <svg class="heart-3d w-10 h-10 md:w-14 md:h-14" viewBox="0 0 32 29.6" xmlns="http://www.w3.org/2000/svg">
                      <defs>
                        <radialGradient id="heartGrad2" cx="30%" cy="30%" r="70%">
                          <stop offset="0%" stop-color="#ff9999" />
                          <stop offset="30%" stop-color="#ff3333" />
                          <stop offset="80%" stop-color="#cc0000" />
                          <stop offset="100%" stop-color="#660000" />
                        </radialGradient>
                      </defs>
                      <path fill="url(#heartGrad2)" d="M23.6,0c-3.4,0-6.3,2.7-7.6,5.6C14.7,2.7,11.8,0,8.4,0C3.8,0,0,3.8,0,8.4c0,9.4,9.5,11.9,16,21.2c6.1-9.3,16-12.1,16-21.2C32,3.8,28.2,0,23.6,0z"/>
                    </svg>
                </div>
            </h1>
            <p class="mt-4 max-w-3xl text-lg md:text-2xl text-gray-700 font-extrabold tracking-wide mx-auto mb-10">
                CONNECTING HEARTS SPREADING SMILES
            </p>
            <div class="flex flex-col sm:flex-row justify-center gap-4">
                <a href="login.php?role=receiver" class="btn-primary text-lg px-8 py-4 flex items-center justify-center gap-2">
                    <i class="fa-solid fa-right-to-bracket"></i> Student Login
                </a>
                <a href="#leaderboard" class="bg-white text-indigo border border-gray-200 hover:border-coral px-8 py-4 rounded-lg font-semibold text-lg transition-all shadow-sm hover:shadow-md flex items-center justify-center gap-2">
                    <i class="fa-solid fa-trophy text-peach"></i> View Leaderboard
                </a>
            </div>
        </div>
    </div>

    <!-- Scrolling Banner -->
    <div class="bg-gradient-primary text-white py-2 overflow-hidden border-y-4 border-peach shadow-lg">
        <marquee behavior="scroll" direction="left" class="text-sm font-bold tracking-widest flex items-center">
            <span class="mx-4"><i class="fa-solid fa-star-crescent text-peach mr-2"></i> WELCOME TO AL MAHABAH DONATION PROGRAM</span>
            <span class="mx-4"><i class="fa-solid fa-bullhorn text-peach mr-2"></i> TARGET FOR THIS MONTH IS EXTENDED</span>
            <span class="mx-4"><i class="fa-solid fa-star-crescent text-peach mr-2"></i> PLEASE SUPPORT OUR INITIATIVE</span>
        </marquee>
    </div>

    <!-- Leaderboard -->
    <section id="leaderboard" class="py-20 px-4 bg-gray-50/50 islamic-pattern-bg">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-12">
                <h2 class="text-4xl md:text-5xl font-extrabold text-gray-900">Leaderboard</h2>
                <p class="text-gray-500 mt-3 max-w-2xl mx-auto">Students and classes live Mahabah collection stats</p>
            </div>
            <div class="grid lg:grid-cols-2 gap-8">
                <div x-data="{ 
                        view: 'overall', 
                        interval: null, 
                        startTimer() { 
                            this.interval = setInterval(() => { 
                                this.view = this.view === 'overall' ? 'today' : (this.view === 'today' ? 'expected' : 'overall') 
                            }, 5000); 
                        }, 
                        stopTimer() { 
                            clearInterval(this.interval); 
                        } 
                    }" 
                    x-init="startTimer()" 
                    @mouseenter="stopTimer()" 
                    @mouseleave="startTimer()"
                    class="rounded-3xl bg-gradient-to-br from-indigo via-magenta to-coral text-white shadow-2xl relative overflow-hidden flex flex-col" style="min-height: 520px;">
                    <div class="absolute -top-10 -right-10 w-40 h-40 bg-white/10 rounded-full blur-2xl"></div>
                    
                    <!-- Overall Top Students -->
                    <div x-show="view === 'overall'" x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col">
                        <div class="flex items-center justify-between mb-6 relative z-10">
                            <h3 class="text-2xl font-extrabold">Top Students</h3>
                            <i class="fa-solid fa-trophy text-peach text-3xl animate-pulse"></i>
                        </div>
                        <div class="space-y-4 relative z-10 flex-1 overflow-y-auto custom-scrollbar pr-2">
                            <?php foreach($home_top_students as $i => $student): ?>
                            <div class="flex items-center gap-4 rounded-2xl bg-white/10 border border-white/10 px-5 py-4 backdrop-blur hover:bg-white/20 transition-all duration-300">
                                <div class="w-11 h-11 rounded-full bg-white text-indigo flex items-center justify-center font-extrabold shadow-md shrink-0">#<?php echo $i + 1; ?></div>
                                <div class="flex-1 ml-2 min-w-0">
                                    <p class="font-black text-white text-sm md:text-lg uppercase line-clamp-2 leading-tight break-words"><?php echo htmlspecialchars($student['name']); ?></p>
                                    <p class="text-xs md:text-sm text-pink-100 truncate mt-0.5"><?php echo htmlspecialchars($student['class_name']); ?> · <?php echo (int)$student['donors']; ?> donors</p>
                                </div>
                                <div class="font-extrabold text-white text-xl shrink-0 ml-2">&#8377;<?php echo number_format($student['total'], 0); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Today's Top Students -->
                    <div x-show="view === 'today'" x-cloak x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col bg-gradient-to-br from-amber-500 via-orange-500 to-rose-500">
                        <div class="flex items-center justify-between mb-6 relative z-10">
                            <h3 class="text-2xl font-extrabold">Today's Top</h3>
                            <i class="fa-solid fa-fire text-yellow-300 text-3xl animate-bounce"></i>
                        </div>
                        <?php if(empty($today_top_students)): ?>
                            <div class="flex-1 flex items-center justify-center relative z-10">
                                <p class="text-white/80 font-bold">No collections recorded today yet.</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-4 relative z-10 flex-1 overflow-y-auto custom-scrollbar pr-2">
                                <?php foreach($today_top_students as $i => $student): ?>
                                <div class="flex items-center gap-4 rounded-2xl bg-white/10 border border-white/10 px-5 py-4 backdrop-blur hover:bg-white/20 transition-all duration-300">
                                    <div class="w-11 h-11 rounded-full bg-white text-orange-600 flex items-center justify-center font-extrabold shadow-md shrink-0">#<?php echo $i + 1; ?></div>
                                    <div class="flex-1 ml-2 min-w-0">
                                        <p class="font-black text-white text-sm md:text-lg uppercase line-clamp-2 leading-tight break-words"><?php echo htmlspecialchars($student['name']); ?></p>
                                        <p class="text-xs md:text-sm text-yellow-100 truncate mt-0.5"><?php echo htmlspecialchars($student['class_name']); ?> · <?php echo (int)$student['donors']; ?> donors today</p>
                                    </div>
                                    <div class="font-extrabold text-white text-xl shrink-0 ml-2">&#8377;<?php echo number_format($student['total'], 0); ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <!-- Top Overall (Incl. Not Received) -->
                    <div x-show="view === 'expected'" x-cloak x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col bg-gradient-to-br from-emerald-600 via-teal-500 to-cyan-500">
                        <div class="flex items-center justify-between mb-6 relative z-10">
                            <h3 class="text-xl md:text-2xl font-extrabold">Top Overall (Incl. Not Received)</h3>
                            <i class="fa-solid fa-medal text-peach text-3xl"></i>
                        </div>
                        <div class="space-y-4 relative z-10 flex-1 overflow-y-auto custom-scrollbar pr-2">
                            <?php foreach($home_top_expected as $i => $student): ?>
                            <div class="flex items-center gap-3 md:gap-4 rounded-2xl bg-white/10 border border-white/10 px-4 py-4 backdrop-blur hover:bg-white/20 transition-all duration-300">
                                <div class="w-9 h-9 md:w-11 md:h-11 rounded-full bg-white text-emerald-700 flex items-center justify-center font-extrabold shadow-md shrink-0 text-sm md:text-base">#<?php echo $i + 1; ?></div>
                                <div class="flex-1 min-w-0">
                                    <p class="font-black text-white text-sm md:text-lg uppercase line-clamp-2 leading-tight break-words"><?php echo htmlspecialchars($student['name']); ?></p>
                                    <p class="text-xs md:text-sm text-teal-100 truncate mt-0.5"><?php echo htmlspecialchars($student['class_name']); ?> · <?php echo (int)$student['donors']; ?> donors</p>
                                </div>
                                <div class="font-extrabold text-white text-lg md:text-xl shrink-0 ml-1">&#8377;<?php echo number_format($student['total'], 0); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div x-data="{ 
                        view: 'classes', 
                        interval: null, 
                        startTimer() { 
                            this.interval = setInterval(() => { 
                                this.view = this.view === 'classes' ? 'today' : (this.view === 'today' ? 'muthawwal' : 'classes') 
                            }, 5000); 
                        }, 
                        stopTimer() { 
                            clearInterval(this.interval); 
                        } 
                    }" 
                    x-init="startTimer()" 
                    @mouseenter="stopTimer()" 
                    @mouseleave="startTimer()"
                    class="rounded-3xl glass-card border border-indigo-100/50 shadow-2xl hover-float flex flex-col relative overflow-hidden" style="min-height: 520px;">
                    <!-- Top Classes View (Overall) -->
                    <div x-show="view === 'classes'" x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex flex-col">
                                <p class="text-xs uppercase tracking-widest text-indigo font-bold mb-1">Overall Rankings</p>
                                <h3 class="text-2xl font-extrabold text-gray-900">Top Classes</h3>
                            </div>
                            <i class="fa-solid fa-ranking-star text-indigo text-4xl drop-shadow-md"></i>
                        </div>
                        <div class="space-y-4 flex-1 overflow-y-auto custom-scrollbar pr-2">
                            <?php foreach($home_top_classes as $i => $class): ?>
                            <div class="flex items-center gap-4 rounded-2xl bg-white border border-indigo-50/80 px-5 py-4 hover:shadow-lg transition-all duration-300 group hover:-translate-y-1">
                                <?php if($i == 0): ?>
                                <div class="w-12 h-12 rounded-full bg-gradient-to-br from-yellow-300 to-yellow-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(250,204,21,0.6)] animate-pulse shrink-0 ring-4 ring-yellow-400/30">
                                    <i class="fa-solid fa-medal text-xl"></i>
                                </div>
                                <?php elseif($i == 1): ?>
                                <div class="w-11 h-11 rounded-full bg-gradient-to-br from-gray-300 to-gray-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(156&#8377;63&#8377;75,0.6)] shrink-0 ring-4 ring-gray-400/30 transition-transform group-hover:scale-110">
                                    <i class="fa-solid fa-medal text-lg"></i>
                                </div>
                                <?php elseif($i == 2): ?>
                                <div class="w-11 h-11 rounded-full bg-gradient-to-br from-orange-400 to-orange-600 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(249&#8377;15,22,0.6)] shrink-0 ring-4 ring-orange-400/30 transition-transform group-hover:scale-110">
                                    <i class="fa-solid fa-medal text-lg"></i>
                                </div>
                                <?php else: ?>
                                <div class="w-11 h-11 rounded-full bg-gradient-primary text-white flex items-center justify-center font-extrabold shadow-sm shrink-0">#<?php echo $i + 1; ?></div>
                                <?php endif; ?>
                                
                                <div class="flex-1 ml-2 min-w-0">
                                    <p class="font-black text-gray-900 text-lg uppercase truncate"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                    <p class="text-sm text-gray-500 truncate"><?php echo (int)$class['donors']; ?> donors</p>
                                </div>
                                <div class="font-extrabold text-indigo text-xl shrink-0 ml-2">&#8377;<?php echo number_format($class['total'], 0); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Today's Top Classes View -->
                    <div x-show="view === 'today'" x-cloak x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col bg-gradient-to-br from-green-50/50 to-teal-50/10">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex flex-col">
                                <p class="text-xs uppercase tracking-widest text-emerald-600 font-bold mb-1">Live Rankings</p>
                                <h3 class="text-2xl font-extrabold text-gray-900">Today's Top Classes</h3>
                            </div>
                            <i class="fa-solid fa-trophy text-apricot text-4xl drop-shadow-md"></i>
                        </div>
                        <?php if(empty($today_top_classes)): ?>
                            <div class="flex-1 flex items-center justify-center">
                                <p class="text-gray-500 font-bold">No collections recorded today yet.</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-4 flex-1 overflow-y-auto custom-scrollbar pr-2">
                                <?php foreach($today_top_classes as $i => $class): ?>
                                <div class="flex items-center gap-4 rounded-2xl bg-white border border-emerald-50/80 px-5 py-4 hover:shadow-lg transition-all duration-300 group hover:-translate-y-1">
                                    <?php if($i == 0): ?>
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-yellow-300 to-yellow-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(250,204,21,0.6)] animate-pulse shrink-0 ring-4 ring-yellow-400/30">
                                        <i class="fa-solid fa-medal text-xl"></i>
                                    </div>
                                    <?php elseif($i == 1): ?>
                                    <div class="w-11 h-11 rounded-full bg-gradient-to-br from-gray-300 to-gray-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(156&#8377;63&#8377;75,0.6)] shrink-0 ring-4 ring-gray-400/30 transition-transform group-hover:scale-110">
                                        <i class="fa-solid fa-medal text-lg"></i>
                                    </div>
                                    <?php elseif($i == 2): ?>
                                    <div class="w-11 h-11 rounded-full bg-gradient-to-br from-orange-400 to-orange-600 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(249&#8377;15,22,0.6)] shrink-0 ring-4 ring-orange-400/30 transition-transform group-hover:scale-110">
                                        <i class="fa-solid fa-medal text-lg"></i>
                                    </div>
                                    <?php else: ?>
                                    <div class="w-11 h-11 rounded-full bg-emerald-500 text-white flex items-center justify-center font-extrabold shadow-sm shrink-0">#<?php echo $i + 1; ?></div>
                                    <?php endif; ?>
                                    
                                    <div class="flex-1 ml-2 min-w-0">
                                        <p class="font-black text-gray-900 text-lg uppercase truncate"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                        <p class="text-sm text-gray-500 truncate"><?php echo (int)$class['donors']; ?> donors today</p>
                                    </div>
                                    <div class="font-extrabold text-emerald-600 text-xl shrink-0 ml-2">&#8377;<?php echo number_format($class['total'], 0); ?></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Muthawwal Standing View -->
                    <div x-show="view === 'muthawwal'" x-cloak x-transition:enter="transition ease-out duration-700 delay-100" x-transition:enter-start="opacity-0 transform translate-x-8" x-transition:enter-end="opacity-100 transform translate-x-0" x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100 transform translate-x-0" x-transition:leave-end="opacity-0 transform -translate-x-8" class="absolute inset-0 p-6 md:p-8 flex flex-col bg-gradient-to-br from-indigo-50/50 to-peach/10">
                        <div class="flex items-center justify-between mb-8">
                            <div class="flex flex-col">
                                <p class="text-xs uppercase tracking-widest text-indigo font-bold mb-1">Live Updates</p>
                                <h3 class="text-3xl font-extrabold text-indigo">Top Batches</h3>
                            </div>
                            <i class="fa-solid fa-trophy text-yellow-500 text-5xl drop-shadow-md"></i>
                        </div>
                        <div class="space-y-6 flex-1 flex flex-col justify-center">
                            <?php foreach($muthawwal_standings as $i => $class): ?>
                            <div class="flex items-center gap-3 md:gap-5 rounded-2xl bg-white border-2 <?php echo $i == 0 ? 'border-yellow-400/50 shadow-yellow-200' : 'border-gray-300/50 shadow-gray-200'; ?> px-4 py-5 md:px-6 md:py-6 shadow-xl transform transition-all duration-500 hover:-translate-y-2">
                                <?php if($i == 0): ?>
                                <div class="w-14 h-14 md:w-16 md:h-16 rounded-full bg-gradient-to-br from-yellow-300 to-yellow-500 text-white flex items-center justify-center font-bold shadow-[0_0_20px_rgba(250,204,21,0.8)] animate-pulse shrink-0 ring-4 ring-yellow-400/50">
                                    <i class="fa-solid fa-crown text-2xl md:text-3xl"></i>
                                </div>
                                <?php else: ?>
                                <div class="w-14 h-14 md:w-16 md:h-16 rounded-full bg-gradient-to-br from-gray-300 to-gray-500 text-white flex items-center justify-center font-bold shadow-[0_0_15px_rgba(156&#8377;63&#8377;75,0.6)] shrink-0 ring-4 ring-gray-400/30">
                                    <i class="fa-solid fa-medal text-xl md:text-2xl"></i>
                                </div>
                                <?php endif; ?>
                                
                                <div class="flex-1 ml-1 sm:ml-2 min-w-0">
                                    <p class="font-black text-gray-900 text-base sm:text-lg md:text-xl uppercase tracking-wide leading-tight break-words"><?php echo htmlspecialchars($class['class_name']); ?></p>
                                    <p class="text-xs sm:text-sm text-gray-500 font-bold mt-1"><?php echo (int)$class['donors']; ?> donors</p>
                                </div>
                                <div class="flex flex-col items-end shrink-0 ml-1 sm:ml-2">
                                    <p class="text-[10px] sm:text-xs text-indigo font-bold uppercase tracking-widest mb-1">Total</p>
                                    <p class="font-extrabold text-indigo text-lg sm:text-xl md:text-2xl">&#8377;<?php echo number_format($class['total'], 0); ?></p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-gray-900 text-white pt-16 pb-8 border-t-4 border-indigo">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-4 gap-8 mb-12">
                <div class="col-span-2">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center overflow-hidden p-1 shadow-md">
                            <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                        </div>
                        <h2 class="text-2xl font-bold">AL MAHABAH</h2>
                    </div>
                    <p class="text-gray-400 mb-6 max-w-sm">
                        Managed by IHYAUSSUNNA MARKAZ STUDENTS' UNION. Dedicated to community welfare and educational support through collective effort.
                    </p>
                    <div class="flex gap-4">
                        <a href="https://www.facebook.com/share/15yC9rqx3pk/" target="_blank" rel="noopener" aria-label="Facebook" class="w-10 h-10 rounded-full bg-gray-800 flex items-center justify-center hover:bg-indigo transition-all duration-300"><i class="fa-brands fa-facebook-f"></i></a>
                        <a href="https://youtube.com/@markazstudentsunionihyauss9613?si=vUmG-JbEltlqI23o" target="_blank" rel="noopener" aria-label="YouTube" class="w-10 h-10 rounded-full bg-gray-800 flex items-center justify-center hover:bg-red-600 transition-all duration-300"><i class="fa-brands fa-youtube text-lg"></i></a>
                        <a href="https://whatsapp.com/channel/0029VavYBRX2v1Iypyxpfj2j" target="_blank" rel="noopener" aria-label="WhatsApp Channel" class="w-10 h-10 rounded-full bg-gray-800 flex items-center justify-center hover:bg-mint transition-all duration-300"><i class="fa-brands fa-whatsapp text-lg"></i></a>
                        <a href="https://www.instagram.com/ihyaussunna_students_union?igsh=MWI2MmNqZmN3eTc4aQ==" target="_blank" rel="noopener" aria-label="Instagram" class="w-10 h-10 rounded-full bg-gray-800 flex items-center justify-center hover:bg-magenta transition-all duration-300"><i class="fa-brands fa-instagram text-lg"></i></a>
                    </div>
                </div>
                
                <div>
                    <h3 class="text-lg font-bold mb-6 text-gray-200">Quick Links</h3>
                    <ul class="space-y-3">
                        <li><a href="#" class="text-gray-400 hover:text-white transition">About Us</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Leaderboard</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Announcements</a></li>
                        <li><a href="login.php" class="text-gray-400 hover:text-white transition">Student Login</a></li>
                    </ul>
                </div>
                
                <div>
                    <h3 class="text-lg font-bold mb-6 text-gray-200">Contact Us</h3>
                    <ul class="space-y-4">
                        <li class="flex items-start gap-3">
                            <i class="fa-solid fa-location-dot mt-1 text-skyblue"></i>
                            <span class="text-gray-400">Ihyaussunna Markaz Campus,<br> Kerala, India</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <i class="fa-solid fa-phone text-skyblue"></i>
                            <span class="text-gray-400">+91 90746 80630<br>+91 7510890163</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <i class="fa-solid fa-envelope text-skyblue"></i>
                            <span class="text-gray-400">info@ihyaussunna.in</span>
                        </li>
                    </ul>
                </div>
            </div>
            
            <div class="border-t border-gray-800 pt-8 flex flex-col md:flex-row justify-between items-center">
                <p class="text-gray-500 text-sm text-center md:text-left mb-4 md:mb-0">
                    &copy; 2026 Ihyaussunna Markaz Students' Union. All rights reserved.
                </p>
                <div class="text-gray-500 text-sm">
                    Designed &amp; Developed by <a href="https://ahrazdesign.com" target="_blank" class="hover:text-coral transition font-medium">ahrazdesign.com</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Script to run counter animation on scroll -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const counters = document.querySelectorAll('.counter');
            const options = {
                duration: 2.5,
                separator: ',',
            };
            
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if(entry.isIntersecting) {
                        const target = entry.target;
                        const endVal = parseInt(target.getAttribute('data-target'));
                        let countUp;
                        if(typeof countUp === 'undefined') {
                            // Basic implementation if library fails to load
                            let start = 0;
                            const increment = endVal / 50;
                            const timer = setInterval(() => {
                                start += increment;
                                if(start >= endVal) {
                                    target.innerText = endVal.toLocaleString('en-IN');
                                    clearInterval(timer);
                                } else {
                                    target.innerText = Math.floor(start).toLocaleString('en-IN');
                                }
                            }, 50);
                        } else {
                            countUp = new countUp.CountUp(target, endVal, options);
                            if (!countUp.error) {
                                countUp.start();
                            }
                        }
                        observer.unobserve(target);
                    }
                });
            }, { threshold: 0.5 });
            
            counters.forEach(counter => {
                observer.observe(counter);
            });
        });
    </script>
</body>
</html>


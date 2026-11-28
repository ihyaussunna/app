<?php
require_once 'config.php';

$error = '';
$is_admin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_name = $_POST['class_name'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if ($is_admin) {
        // Admin bypass
        $_SESSION['leader_logged_in'] = true;
        $_SESSION['leader_class'] = $class_name;
        header('Location: dashboard-class.php');
        exit;
    } else {
        $stmt = $conn->prepare("SELECT * FROM class_leaders WHERE class_name = ? AND password = ?");
        $stmt->bind_param("ss", $class_name, $password);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $leader = $result->fetch_assoc();
            $_SESSION['leader_logged_in'] = true;
            $_SESSION['leader_class'] = $leader['class_name'];
            header('Location: dashboard-class.php');
            exit;
        } else {
            $error = 'Invalid class or password.';
        }
    }
}

// Fetch classes for dropdown
$classes = [];
$c_res = $conn->query("SELECT DISTINCT class_name FROM receivers ORDER BY class_name");
if($c_res) {
    while($r = $c_res->fetch_assoc()) {
        $classes[] = $r['class_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Leader Login | AL MAHABAH Donation Program</title>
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
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link rel="stylesheet" href="styles.css?v=2.5">
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="bg-gray-50 antialiased">

    <div class="min-h-screen flex">
        <!-- Left Side - Branding -->
        <div class="hidden lg:flex lg:w-1/2 bg-gradient-primary relative overflow-hidden items-center justify-center">
            <div class="absolute top-0 -left-4 w-80 h-80 bg-magenta rounded-full mix-blend-screen filter blur-3xl opacity-25 animate-pulse"></div>
            <div class="absolute bottom-0 -right-4 w-80 h-80 bg-sky rounded-full mix-blend-screen filter blur-3xl opacity-35 animate-pulse"></div>
            <div class="absolute inset-0 opacity-5 bg-[url('data:image/svg+xml,%3Csvg width=\'60\' height=\'60\' viewBox=\'0 0 60 60\' xmlns=\'http://www.w3.org/2000/svg\'%3E%3Cg fill=\'none\' fill-rule=\'evenodd\'%3E%3Cg fill=\'%23ffffff\' fill-opacity=\'1\'%3E%3Cpath d=\'M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z\'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E')]"></div>
            <div class="relative z-10 text-center px-12 text-white">
                <div class="w-24 h-24 bg-white rounded-full flex items-center justify-center mx-auto mb-8 shadow-2xl p-2 border-2 border-white/20 overflow-hidden">
                    <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                </div>
                <h1 class="text-4xl font-extrabold mb-4 tracking-tight">AL MAHABAH Donation Program</h1>
                <p class="text-pink-100/90 text-lg max-w-md mx-auto">
                    A community-driven initiative managed by Ihyaussunna Markaz Students' Union to support education and welfare.
                </p>
            </div>
        </div>

        <!-- Right Side - Login Form -->
        <div class="w-full lg:w-1/2 flex items-center justify-center p-8 bg-white relative">
            <a href="index.php" class="absolute top-8 left-8 text-gray-500 hover:text-indigo transition flex items-center gap-2 font-semibold">
                <i class="fa-solid fa-arrow-left"></i> Back to Home
            </a>

            <div class="w-full max-w-md">
                <div class="text-center mb-10">
                    <div class="lg:hidden w-16 h-16 bg-white rounded-full flex items-center justify-center mx-auto mb-4 shadow-lg overflow-hidden border border-gray-150 p-1.5">
                        <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
                    </div>
                    <h2 class="text-3xl font-bold text-gray-900 mb-2">Class Leader Login</h2>
                    <p class="text-gray-500 text-sm">Please sign in to access your class dashboard</p>
                </div>

                <?php if($error): ?>
                <div class="bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded-lg mb-6 flex items-center gap-2">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
                <?php endif; ?>

                <form method="POST" action="leader-login.php" class="space-y-5" x-data="{ selectedClass: '<?php echo isset($_POST['class_name']) ? addslashes($_POST['class_name']) : ''; ?>' }">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Class</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-graduation-cap"></i>
                            </div>
                            <select name="class_name" x-model="selectedClass" class="input-field pl-10 appearance-none bg-white" required>
                                <option value="" disabled>Select your class</option>
                                <?php foreach($classes as $c): ?>
                                    <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-gray-400">
                                <i class="fa-solid fa-chevron-down text-xs"></i>
                            </div>
                        </div>
                    </div>

                    <?php if(!$is_admin): ?>
                    <div x-show="selectedClass" x-transition x-cloak>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-medium text-gray-700">Password</label>
                        </div>
                        <div class="relative" x-data="{ show: false }">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-lock"></i>
                            </div>
                            <input :type="show ? 'text' : 'password'" name="password" class="input-field pl-10 pr-10" placeholder="••••••••">
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-indigo focus:outline-none transition-colors duration-200">
                                <i class="fa-solid" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="bg-indigo-50 text-indigo-700 p-3 rounded-lg text-sm text-center mb-4 border border-indigo-100">
                        <i class="fa-solid fa-shield-halved mr-1"></i> Admin session active. No password required.
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="w-full btn-primary py-3 text-lg mt-6" :disabled="!selectedClass">
                        Sign In
                    </button>
                </form>

            </div>
        </div>
    </div>

</body>
</html>

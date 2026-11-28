<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration | AL MAHABAH Donation Program</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        darkblue: '#4c1d95',
                        royalblue: '#8b5cf6',
                        skyblue: '#f3e8ff',
                        cyanblue: '#c4b5fd',
                    }
                }
            }
        }
    </script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="styles.css">
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="bg-gray-50 antialiased islamic-pattern-bg min-h-screen py-10 px-4 sm:px-6 lg:px-8 flex items-center justify-center">

    <div class="max-w-4xl w-full">
        <!-- Header -->
        <div class="text-center mb-8">
            <a href="index.php" class="inline-flex items-center justify-center w-16 h-16 bg-white rounded-full shadow-lg overflow-hidden border border-gray-150 p-2 mb-4 hover:scale-105 transition-transform">
                <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full object-contain">
            </a>
            <h2 class="text-3xl font-extrabold text-gray-900">Become a Campaigner</h2>
            <p class="mt-2 text-gray-600">Register to start collecting for the AL MAHABAH Donation Program</p>
        </div>

        <!-- Form Card -->
        <div class="glass-card bg-white rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <!-- Alert -->
            <div class="bg-blue-50 border-l-4 border-royalblue p-4 mb-6">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="fa-solid fa-circle-info text-royalblue mt-0.5"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-darkblue font-medium">
                            Admin approval is required before you can access the dashboard and start generating receipts.
                        </p>
                    </div>
                </div>
            </div>

            <form action="login.php" class="p-8 pt-2">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    
                    <!-- Full Name -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Full Name *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-user"></i>
                            </div>
                            <input type="text" class="input-field pl-10" placeholder="Enter your full name" required>
                        </div>
                    </div>

                    <!-- Attendance -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Attendance Number (HN) *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-id-card"></i>
                            </div>
                            <input type="text" class="input-field pl-10" placeholder="Enter attendance number" required>
                        </div>
                    </div>

                    <!-- Class -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Class *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-graduation-cap"></i>
                            </div>
                            <select class="input-field pl-10 appearance-none bg-white" required>
                                <option value="" disabled selected>Select your class</option>
                                <option value="U1">U1</option>
                                <option value="U2">U2</option>
                                <option value="UT3">UT3</option>
                                <option value="UT4">UT4</option>
                                <option value="UH3">UH3</option>
                                <option value="UH4">UH4</option>
                                <option value="S3">S3</option>
                                <option value="S4">S4</option>
                                <option value="ID3">ID3</option>
                                <option value="ID4">ID4</option>
                                <option value="NF3">NF3</option>
                                <option value="NF4">NF4</option>
                                <option value="THQ">THQ</option>
                                <option value="L3">L3</option>
                                <option value="L4">L4</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center px-2 pointer-events-none text-gray-400">
                                <i class="fa-solid fa-chevron-down text-xs"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Place -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Place / Hometown *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-location-dot"></i>
                            </div>
                            <input type="text" class="input-field pl-10" placeholder="Enter your place" required>
                        </div>
                    </div>

                    <!-- Phone Number -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Phone Number *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-phone"></i>
                            </div>
                            <input type="tel" class="input-field pl-10" placeholder="10-digit mobile number" required>
                        </div>
                    </div>

                    <!-- WhatsApp Number -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp Number *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-brands fa-whatsapp text-green-500"></i>
                            </div>
                            <input type="tel" class="input-field pl-10 border-green-100 focus:border-green-400 focus:ring-green-200" placeholder="WhatsApp number" required>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">For receiving notifications and sharing receipts.</p>
                    </div>

                    <!-- Password -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Password *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-lock"></i>
                            </div>
                            <input type="password" class="input-field pl-10" placeholder="Create a password" required>
                        </div>
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                <i class="fa-solid fa-shield-check"></i>
                            </div>
                            <input type="password" class="input-field pl-10" placeholder="Re-enter password" required>
                        </div>
                    </div>


                </div>

                <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="text-sm text-gray-600">
                        Already registered? <a href="login.php?role=receiver" class="font-bold text-royalblue hover:underline">Log in here</a>
                    </div>
                    <button type="submit" class="btn-primary w-full sm:w-auto px-8 py-3 text-lg flex items-center justify-center gap-2">
                        Submit Application <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

</body>
</html>

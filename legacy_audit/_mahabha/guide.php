<?php
// guide.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AL MAHABAH - Campaigner Guide</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Anek+Malayalam:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }
        .ml-font {
            font-family: 'Anek Malayalam', sans-serif;
        }
        
        /* Custom Colors based on AL MAHABAH theme */
        .text-indigo { color: #0f4c81; } /* Mapped to darkblue */
        .bg-indigo { background-color: #0f4c81; } /* Mapped to darkblue */
        .text-peach { color: #FDD884; } /* accentgold */
        .bg-indigo-50 { background-color: #f0f9ff; } /* skyblue */
        .text-emerald-500 { color: #2ba9e0; } /* cyanblue */
        .text-emerald-600 { color: #1b6fa8; } /* royalblue */
        .bg-emerald-100 { background-color: #e0f2fe; }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .gradient-text {
            background: linear-gradient(135deg, #4338ca, #ec4899, #f43f5e);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .islamic-pattern-bg {
            background-color: #f8fafc;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M54.627 0l.83.83-2.69 2.69-.83-.83L54.627 0zM57 15.373l-.83-.83 2.69-2.69.83.83L57 15.373zM54.627 60l.83-.83-2.69-2.69-.83.83L54.627 60zM57 44.627l-.83.83 2.69 2.69.83-.83L57 44.627zM24.627 0l.83.83-2.69 2.69-.83-.83L24.627 0zM27 15.373l-.83-.83 2.69-2.69.83.83L27 15.373zM24.627 60l.83-.83-2.69-2.69-.83.83L24.627 60zM27 44.627l-.83.83 2.69 2.69.83-.83L27 44.627zM34.627 30l.83.83-2.69 2.69-.83-.83L34.627 30zM37 45.373l-.83-.83 2.69-2.69.83.83L37 45.373zM34.627 90l.83-.83-2.69-2.69-.83.83L34.627 90zM37 74.627l-.83.83 2.69 2.69.83-.83L37 74.627zM4.627 30l.83.83-2.69 2.69-.83-.83L4.627 30zM7 45.373l-.83-.83 2.69-2.69.83.83L7 45.373zM4.627 90l.83-.83-2.69-2.69-.83.83L4.627 90zM7 74.627l-.83.83 2.69 2.69.83-.83L7 74.627zM15 15a15 15 0 1 1 0-30 15 15 0 0 1 0 30zm0-2a13 13 0 1 0 0-26 13 13 0 0 0 0 26zm30 0a15 15 0 1 1 0-30 15 15 0 0 1 0 30zm0-2a13 13 0 1 0 0-26 13 13 0 0 0 0 26zm-15 30a15 15 0 1 1 0-30 15 15 0 0 1 0 30zm0-2a13 13 0 1 0 0-26 13 13 0 0 0 0 26zm-15 30a15 15 0 1 1 0-30 15 15 0 0 1 0 30zm0-2a13 13 0 1 0 0-26 13 13 0 0 0 0 26zm30 0a15 15 0 1 1 0-30 15 15 0 0 1 0 30zm0-2a13 13 0 1 0 0-26 13 13 0 0 0 0 26z' fill='%234338ca' fill-opacity='0.03' fill-rule='evenodd'/%3E%3C/svg%3E");
        }
    </style>
    <link rel="icon" type="image/png" href="favicon.png">
</head>
<body class="islamic-pattern-bg text-gray-800" x-data="{ lang: 'en' }">

    <!-- Navbar -->
    <nav class="bg-white/90 backdrop-blur-md shadow-sm sticky top-0 z-50 border-b border-indigo-100">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-20 items-center">
                <div class="flex items-center gap-3">
                    <a href="index.php" class="flex-shrink-0 flex items-center hover:opacity-80 transition-opacity">
                        <div class="w-12 h-12 bg-white rounded-full flex items-center justify-center shadow-lg overflow-hidden border border-gray-150 p-1">
                            <img src="uploads/mahabba_logo.png" alt="Logo" class="w-full h-full object-contain" onerror="this.style.display='none'">
                        </div>
                        <h1 class="ml-3 text-xl font-extrabold text-darkblue leading-tight flex items-center gap-2">
                            MAHABAH
                        </h1>
                    </a>
                </div>
                
                <div class="flex items-center gap-4">
                    <a href="index.php" class="text-sm font-semibold text-gray-600 hover:text-indigo hidden sm:block">Home</a>
                    
                    <!-- Language Toggle -->
                    <div class="bg-indigo-50 p-1 rounded-xl flex items-center border border-indigo-100 shadow-inner">
                        <button @click="lang = 'en'" :class="lang === 'en' ? 'bg-white shadow text-indigo' : 'text-gray-500 hover:text-indigo'" class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all">English</button>
                        <button @click="lang = 'ml'" :class="lang === 'ml' ? 'bg-white shadow text-indigo' : 'text-gray-500 hover:text-indigo'" class="px-4 py-1.5 rounded-lg text-sm font-bold transition-all ml-font">മലയാളം</button>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Header Section -->
    <div class="bg-gradient-to-b from-indigo-50 to-transparent pt-12 pb-8">
        <div class="max-w-4xl mx-auto px-4 text-center">
            <div class="inline-block px-4 py-1.5 rounded-full bg-indigo-100 text-indigo font-bold text-xs uppercase tracking-widest mb-4">Documentation</div>
            
            <h2 x-show="lang === 'en'" class="text-4xl md:text-5xl font-black text-gray-900 tracking-tight mb-4">Campaigner Guide (A-Z)</h2>
            <h2 x-show="lang === 'ml'" class="text-4xl md:text-5xl font-black text-gray-900 tracking-tight mb-4 ml-font leading-tight">റിസീവർമാർക്കുള്ള സമ്പൂർണ്ണ വഴികാട്ടി</h2>
            
            <p x-show="lang === 'en'" class="text-lg text-gray-600 max-w-2xl mx-auto mb-8">Everything you need to know about logging in and generating collection receipts quickly and securely.</p>
            <p x-show="lang === 'ml'" class="text-lg text-gray-600 max-w-2xl mx-auto ml-font mb-8">ലോഗിൻ ചെയ്യുന്നതിനെക്കുറിച്ചും എളുപ്പത്തിൽ രസീതുകൾ ഉണ്ടാക്കുന്നതിനെക്കുറിച്ചും നിങ്ങൾ അറിഞ്ഞിരിക്കേണ്ട എല്ലാ കാര്യങ്ങളും.</p>
            
            <!-- Tutorial Video -->
            <div class="max-w-3xl mx-auto mt-6 rounded-2xl overflow-hidden shadow-2xl border-4 border-white">
                <video controls class="w-full bg-black aspect-video" poster="uploads/mahabba_logo.png">
                    <source src="uploads/tutorial.mp4" type="video/mp4">
                    Your browser does not support the video tag.
                </video>
            </div>
            <p class="text-sm text-gray-500 mt-3" x-show="lang === 'en'">Watch the video tutorial above, or read the step-by-step instructions below.</p>
            <p class="text-sm text-gray-500 mt-3 ml-font" x-show="lang === 'ml'">മുകളിലുള്ള വീഡിയോ ട്യൂട്ടോറിയൽ കാണുക, അല്ലെങ്കിൽ താഴെയുള്ള നിർദ്ദേശങ്ങൾ വായിക്കുക.</p>
        </div>
    </div>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-4 py-12 pb-24">
        
        <!-- Step 1 -->
        <div class="glass-card rounded-3xl p-6 md:p-10 mb-10 border border-indigo-100 shadow-xl shadow-indigo-100/50 flex flex-col md:flex-row items-center gap-10">
            <div class="flex-1 space-y-6">
                <div class="w-14 h-14 rounded-2xl bg-indigo text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-indigo/40">1</div>
                
                <div x-show="lang === 'en'">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">Secure Login</h3>
                    <p class="text-gray-600 leading-relaxed text-lg">To access your dashboard, navigate to the <a href="login.php?role=receiver" class="text-indigo font-bold hover:underline">Campaigner Login</a> page. Enter your assigned <span class="font-bold text-gray-800">HN Number</span> and <span class="font-bold text-gray-800">Password</span>, then click 'Sign In'. You can check the "Remember me" box to stay logged in on your device.</p>
                </div>
                
                <div x-show="lang === 'ml'" class="ml-font">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">ലോഗിൻ ചെയ്യുക</h3>
                    <p class="text-gray-600 leading-relaxed text-lg">നിങ്ങളുടെ ഡാഷ്‌ബോർഡിൽ പ്രവേശിക്കുന്നതിനായി, <a href="login.php?role=receiver" class="text-indigo font-bold hover:underline">റിസീവർ ലോഗിൻ</a> പേജിൽ പോവുക. നിങ്ങൾക്ക് നൽകിയിട്ടുള്ള <span class="font-bold text-gray-800">HN നമ്പറും</span> <span class="font-bold text-gray-800">പാസ്‌വേഡും</span> നൽകിയ ശേഷം 'Sign In' എന്നതിൽ ക്ലിക്ക് ചെയ്യുക. ലോഗിൻ നിലനിർത്താൻ "Remember me" ടിക്ക് ചെയ്യാവുന്നതാണ്.</p>
                </div>
            </div>
            <div class="md:w-5/12 w-full">
                <div class="bg-gradient-to-tr from-indigo-100 to-pink-100 rounded-3xl p-2 shadow-inner border border-white">
                    <img src="uploads/guide_login.png" alt="Login Illustration" class="w-full h-auto rounded-2xl shadow-lg object-cover" onerror="this.src='https://images.unsplash.com/photo-1614064641913-6b7140414c71?w=800&q=80'">
                </div>
            </div>
        </div>

        <!-- Step 2 -->
        <div class="glass-card rounded-3xl p-6 md:p-10 mb-10 border border-indigo-100 shadow-xl shadow-indigo-100/50 flex flex-col md:flex-row-reverse items-center gap-10">
            <div class="flex-1 space-y-6">
                <div class="w-14 h-14 rounded-2xl bg-indigo text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-indigo/40">2</div>
                
                <div x-show="lang === 'en'">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">Add Donation Details</h3>
                    <p class="text-gray-600 leading-relaxed text-lg">From your dashboard, click on the <span class="bg-indigo-50 text-indigo px-2 py-1 rounded font-bold">Add New Donation</span> button. Fill in the donor's Name, Place, and Donation Amount. You can specify whether it's a "One-time" contribution or a "Monthly" plan using the provided tabs.</p>
                </div>
                
                <div x-show="lang === 'ml'" class="ml-font">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">സംഭാവന ചേർക്കുക</h3>
                    <p class="text-gray-600 leading-relaxed text-lg">നിങ്ങളുടെ ഡാഷ്‌ബോർഡിലെ <span class="bg-indigo-50 text-indigo px-2 py-1 rounded font-bold font-sans">Add New Donation</span> ബട്ടണിൽ ക്ലിക്ക് ചെയ്യുക. ദാതാവിന്റെ പേര്, സ്ഥലം, തുക എന്നിവ പൂരിപ്പിക്കുക. ഇത് "One-time" (ഒറ്റത്തവണ) ആണോ അതോ "Monthly" (പ്രതിമാസ) പ്ലാൻ ആണോ എന്നും നിങ്ങൾക്ക് തിരഞ്ഞെടുക്കാം.</p>
                </div>
            </div>
            <div class="md:w-5/12 w-full">
                <div class="bg-gradient-to-tr from-teal-50 to-emerald-100 rounded-3xl p-2 shadow-inner border border-white">
                    <img src="uploads/guide_receipt.png" alt="Receipt Illustration" class="w-full h-auto rounded-2xl shadow-lg object-cover" onerror="this.src='https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?w=800&q=80'">
                </div>
            </div>
        </div>

        <!-- Step 3 -->
        <div class="glass-card rounded-3xl p-6 md:p-10 border border-indigo-100 shadow-xl shadow-indigo-100/50 flex flex-col md:flex-row items-center gap-10">
            <div class="flex-1 space-y-6">
                <div class="w-14 h-14 rounded-2xl bg-indigo text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-indigo/40">3</div>
                
                <div x-show="lang === 'en'">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">Generate & Share</h3>
                    <p class="text-gray-600 leading-relaxed text-lg mb-4">Click <span class="bg-indigo text-white px-2 py-1 rounded font-bold">Generate Receipt</span>. A beautiful digital receipt will be created instantly.</p>
                    <p class="text-gray-600 leading-relaxed text-lg">You can immediately share this receipt with the donor by clicking the <span class="text-emerald-600 font-bold"><i class="fa-brands fa-whatsapp"></i> Share on WhatsApp</span> button, or you can download it directly as a high-quality PDF.</p>
                </div>
                
                <div x-show="lang === 'ml'" class="ml-font">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">രസീത് ഉണ്ടാക്കുക & ഷെയർ ചെയ്യുക</h3>
                    <p class="text-gray-600 leading-relaxed text-lg mb-4"><span class="bg-indigo text-white px-2 py-1 rounded font-bold font-sans">Generate Receipt</span> ബട്ടണിൽ ക്ലിക്ക് ചെയ്യുക. ഉടനടി മനോഹരമായ ഒരു ഡിജിറ്റൽ രസീത് തയ്യാറാക്കப்படும்.</p>
                    <p class="text-gray-600 leading-relaxed text-lg">ഈ രസീത് <span class="text-emerald-600 font-bold font-sans"><i class="fa-brands fa-whatsapp"></i> Share on WhatsApp</span> ബട്ടണിൽ ക്ലിക്ക് ചെയ്ത് ദാതാവിന് ഉടൻ തന്നെ അയക്കാവുന്നതാണ്. കൂടാതെ ഇത് PDF ആയി നിങ്ങളുടെ ഫോണിലേക്ക് ഡൗൺലോഡ് ചെയ്യാനും സാധിക്കും.</p>
                </div>
            </div>
            <div class="md:w-5/12 w-full flex justify-center items-center">
                <div class="flex gap-4">
                    <div class="w-20 h-20 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-500 text-4xl shadow-lg border-4 border-white animate-bounce" style="animation-duration: 2s;">
                        <i class="fa-brands fa-whatsapp"></i>
                    </div>
                    <div class="w-20 h-20 rounded-full bg-red-100 flex items-center justify-center text-red-500 text-4xl shadow-lg border-4 border-white animate-bounce" style="animation-duration: 2.5s; animation-delay: 0.5s;">
                        <i class="fa-solid fa-file-pdf"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 4 -->
        <div class="glass-card rounded-3xl p-6 md:p-10 border border-indigo-100 shadow-xl shadow-indigo-100/50 flex flex-col md:flex-row-reverse items-center gap-10 mt-10">
            <div class="flex-1 space-y-6">
                <div class="w-14 h-14 rounded-2xl bg-indigo text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-indigo/40">4</div>
                
                <div x-show="lang === 'en'">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">My Collections History</h3>
                    <p class="text-gray-600 leading-relaxed text-lg mb-4">Navigate to the <span class="font-bold text-indigo">My Collections</span> tab to view a complete history of all your donations.</p>
                    <p class="text-gray-600 leading-relaxed text-lg">You can click 'View' on any past record to open the receipt again, download it as a PDF, or share it on WhatsApp at any time as per your needs.</p>
                </div>
                
                <div x-show="lang === 'ml'" class="ml-font">
                    <h3 class="text-2xl md:text-3xl font-extrabold text-gray-900 mb-4">എന്റെ കളക്ഷനുകൾ (My Collections)</h3>
                    <p class="text-gray-600 leading-relaxed text-lg mb-4"><span class="font-bold text-indigo font-sans">My Collections</span> ടാബിൽ പോയാൽ നിങ്ങൾ ഇതുവരെ ചെയ്ത എല്ലാ സംഭാവനകളുടെയും വിവരങ്ങൾ കാണാൻ കഴിയും.</p>
                    <p class="text-gray-600 leading-relaxed text-lg">ഇതിൽ ലിസ്റ്റ് ചെയ്തിട്ടുള്ള പഴയ രസീതുകൾ <span class="bg-indigo-50 text-indigo px-2 py-1 rounded font-bold font-sans">View</span> ബട്ടൺ വഴി വീണ്ടും തുറന്ന് കാണാനും, PDF ആയി ഡൗൺലോഡ് ചെയ്യാനും, ആവശ്യമുള്ളപ്പോൾ വാട്ട്‌സ്ആപ്പ് വഴി ആർക്കും ഷെയർ ചെയ്യാനും ഇതിലൂടെ സാധിക്കും.</p>
                </div>
            </div>
            <div class="md:w-5/12 w-full flex justify-center items-center">
                <div class="w-32 h-32 rounded-full bg-gradient-to-tr from-indigo-100 to-indigo-50 flex items-center justify-center text-indigo text-6xl shadow-xl border-4 border-white hover:scale-110 transition-transform">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-12">
            <a href="login.php?role=receiver" class="inline-block bg-gradient-to-r from-indigo-600 to-indigo-500 text-white font-black py-4 px-10 rounded-2xl shadow-xl hover:shadow-indigo-500/30 hover:-translate-y-1 transition-all">
                <span x-show="lang === 'en'">Go to Login <i class="fa-solid fa-arrow-right ml-2"></i></span>
                <span x-show="lang === 'ml'" class="ml-font text-lg">ലോഗിൻ ചെയ്യുക <i class="fa-solid fa-arrow-right ml-2"></i></span>
            </a>
        </div>

    </main>

</body>
</html>

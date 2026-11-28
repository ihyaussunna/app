
>     <script>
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
      <!-- Chart.js -->
      <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
      <!-- Export Libraries -->
      <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
      <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
      <script 
src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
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
  <body class="bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100 transition-colors duration-300 antialiased 
font-sans">
  
      <div class="flex h-screen overflow-hidden">
          
          <!-- Mobile sidebar backdrop -->
          <div x-show="sidebarOpen" class="fixed inset-0 z-40 transition-opacity bg-black bg-opacity-50 lg:hidden" 
@click="sidebarOpen = false" x-transition:enter="transition-opacity ease-out duration-300" 
x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity 
ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
  
          <!-- Sidebar -->
          <div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'" class="fixed inset-y-0 
left-0 z-50 w-64 overflow-y-auto transition duration-300 transform bg-indigo lg:translate-x-0 lg:static lg:inset-0 
text-white shadow-2xl flex flex-col border-r border-indigo-800/30">
              <!-- Brand / Logo -->
              <div class="flex items-center justify-center py-6 border-b border-indigo-800/20">
                  <div class="flex items-center gap-3">
                      <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center shadow-lg 
overflow-hidden border border-indigo-800/10 p-1">
                          <img src="uploads/mahabba_logo.png" alt="AL MAHABAH Logo" class="w-full h-full 
object-contain">
                      </div>
                      <span class="text-2xl font-extrabold tracking-wider bg-gradient-to-r from-cream via-peach 
to-apricot bg-clip-text text-transparent">AL MAHABAH</span>
                  </div>
              </div>
  
              <!-- Admin Profile Section -->
              <div class="mt-6 px-6 text-center">
                  <div class="relative inline-block">
                      <img :src="'https://ui-avatars.com/api/?name=Admin+Console&background=9A004B&color=fff'" 
class="w-16 h-16 rounded-full mx-auto border-3 border-indigo-400/50 shadow-xl transition-transform duration-300 
hover:scale-105">
                      <span class="absolute bottom-0 right-0 block h-4 w-4 rounded-full ring-2 ring-indigo 
bg-mint"></span>
                  </div>
                  <h3 class="font-bold text-md text-cream mt-2">Admin Portal</h3>
                  <p class="text-indigo-200 text-xs">Super Admin</p>
              </div>
  
              <!-- Navigation Items -->
              <nav class="mt-8 px-4 flex-grow space-y-1.5">
                  <a @click="currentTab = 'overview'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'overview', 
'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'overview'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-chart-pie w-6 text-lg" :class="currentTab === 'overview' ? 'text-coral' : 
'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Analytics</span>
                  </a>
                  <a @click="currentTab = 'donations'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'donations', 
'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'donations'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-indian-rupee-sign w-6 text-lg" :class="currentTab === 'donations' ? 
'text-coral' : 'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Donation Entries</span>
                  </a>
                  <a @click="currentTab = 'verify'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'verify', 
'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'verify'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-check-double w-6 text-lg" :class="currentTab === 'verify' ? 'text-coral' : 
'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Verify Physical</span>
                  </a>
                  <a @click="currentTab = 'students'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'students', 
'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'students'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-users w-6 text-lg" :class="currentTab === 'students' ? 'text-coral' : 
'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Manage Campaigners</span>
                  </a>
                  <a @click="currentTab = 'student_stats'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 
'student_stats', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 
'student_stats'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-chart-bar w-6 text-lg" :class="currentTab === 'student_stats' ? 
'text-coral' : 'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Receiver Stats</span>
                  </a>
                  <a @click="currentTab = 'donors'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 'donors', 
'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 'donors'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-address-book w-6 text-lg" :class="currentTab === 'donors' ? 'text-coral' : 
'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Donors Directory</span>
                  </a>
                  <a @click="currentTab = 'class_rankings'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 
'class_rankings', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 
'class_rankings'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-ranking-star w-6 text-lg" :class="currentTab === 'class_rankings' ? 
'text-coral' : 'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Class Rankings</span>
                  </a>
                  <a @click="currentTab = 'class_collections'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 
'class_collections', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 
'class_collections'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-hand-holding-dollar w-6 text-lg" :class="currentTab === 
'class_collections' ? 'text-coral' : 'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Class Collections</span>
                  </a>
                  <a @click="currentTab = 'class_dashboard'; sidebarOpen = false" 
                     :class="{'bg-white/10 text-cream border-l-4 border-coral font-bold': currentTab === 
'class_dashboard', 'text-indigo-100 hover:bg-white/5 border-l-4 border-transparent hover:text-white': currentTab !== 
'class_dashboard'}" 
                     class="flex items-center px-4 py-3 rounded-r-lg cursor-pointer transition-all duration-200">
                      <i class="fa-solid fa-laptop-code w-6 text-lg" :class="currentTab === 'class_dashboard' ? 
'text-coral' : 'text-indigo-200'"></i>
                      <span class="mx-2 text-sm">Class Dashboard</span>
                  </a>
              </nav>
  
              <!-- Sidebar Footer / Developer Tools Link -->
              <div class="p-4 border-t border-indigo-800/30 bg-indigo-950/20">
                  <a href="developer.php" class="flex items-center px-4 py-2.5 rounded-lg text-sm text-indigo-200 
hover:text-white hover:bg-white/5 transition-all">
                      <i class="fa-solid fa-code w-6 text-md text-coral"></i>
                      <span class="mx-2 font-semibold">Developer Tools</span>
                  </a>
                  <a href="index.php" class="flex items-center px-4 py-2 mt-1 rounded-lg text-sm text-indigo-300 
hover:text-white hover:bg-red-500/10 transition-all">
                      <i class="fa-solid fa-right-from-bracket w-6 text-md text-crimson"></i>
                      <span class="mx-2">Logout</span>
                  </a>
              </div>
          </div>
  
          <!-- Main Content Page Wrapper -->
          <div class="flex-1 flex flex-col min-w-0 overflow-y-auto bg-gray-50 dark:bg-gray-950 transition-colors 
duration-300">
              
              <!-- Top Header -->
              <header class="bg-white dark:bg-gray-900 border-b border-gray-200/80 dark:border-gray-800/50 px-6 py-4 
flex justify-between items-center sticky top-0 z-40 transition-colors">
                  <!-- Left: Burger Menu and Title -->
                  <div class="flex items-center gap-4">
                      <button @click="sidebarOpen = true" class="text-gray-500 dark:text-gray-400 hover:text-gray-700 
dark:hover:text-white focus:outline-none lg:hidden">
                          <i class="fa-solid fa-bars text-xl"></i>
                      </button>
                      <h1 class="text-xl font-extrabold text-gray-950 dark:text-white tracking-tight" x-text="
                          currentTab === 'overview' ? 'Dashboard Analytics' :
                          currentTab === 'donations' ? 'Donation Entries' :
                          currentTab === 'verify' ? 'Physical Collections Verification' :
                          currentTab === 'students' ? 'Manage Campaigners Data' :
                          currentTab === 'student_stats' ? 'Receiver Statistics' :
                          'Donors Directory'
                      "></h1>
                  </div>
  
                  <!-- Right: Actions & Theme Toggler -->
                  <div class="flex items-center gap-4">
                      <!-- Theme Toggler -->
                      <button @click="darkMode = !darkMode" class="p-2.5 rounded-xl bg-gray-100 dark:bg-gray-800 
text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 transition shadow-inner">
                          <i class="fa-solid text-md" :class="darkMode ? 'fa-sun text-peach' : 'fa-moon 
text-indigo'"></i>
                      </button>
                      
                      <!-- Quick Profile Badge -->
                      <div class="hidden sm:flex items-center gap-3 px-3 py-1.5 rounded-full bg-gray-50 
dark:bg-gray-800 border border-gray-150 dark:border-gray-700/50">
                          <div class="w-8 h-8 rounded-full bg-indigo/10 flex items-center justify-center text-indigo 
dark:text-coral font-bold text-sm">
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
                              <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Welcome back, Admin. Here is 
what's happening today.</p>
                          </div>
                          <button onclick="downloadOverviewPdf()" class="bg-white dark:bg-gray-800 border 
border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 
font-bold py-2 px-4 rounded-lg shadow-sm transition text-sm flex items-center gap-2">
                              <i class="fa-solid fa-download"></i> Export PDF
                          </button>
                      </div>
  
                      <!-- Top Stats (Redesigned with Premium 11-Color Palette & Dark Mode compatibility) -->
                      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                          <!-- Stat Card 1: Total Collection -->
                          <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 
dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                              <div class="flex items-center justify-between mb-4">
                                  <div class="w-10 h-10 bg-mint text-white rounded-xl flex items-center justify-center 
shadow-md">
                                      <i class="fa-solid fa-indian-rupee-sign text-lg"></i>
                                  </div>
                                  <span class="text-xs font-bold text-mint bg-mint/10 dark:bg-mint/20 px-2.5 py-1 
rounded-full">+12%</span>
                              </div>
                              <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider 
mb-1">Total Collection</p>
                              <h3 class="text-2xl font-black text-gray-950 dark:text-white">&#8377; <?php echo 
number_format($total_collection, 2); ?></h3>
                          </div>
                          <!-- Stat Card 2: Total Students -->
                          <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 
dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                              <div class="flex items-center justify-between mb-4">
                                  <div class="w-10 h-10 bg-sky text-white rounded-xl flex items-center justify-center 
shadow-md">
                                      <i class="fa-solid fa-users text-lg"></i>
                                  </div>
                              </div>
                              <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider 
mb-1">Total Students</p>
                              <h3 class="text-2xl font-black text-gray-950 dark:text-white"><?php echo 
number_format($total_students); ?></h3>
                          </div>
                          <!-- Stat Card 3: Today's Entry -->
                          <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 
dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                              <div class="flex items-center justify-between mb-4">
                                  <div class="w-10 h-10 bg-crimson text-white rounded-xl flex items-center 
justify-center shadow-md">
                                      <i class="fa-solid fa-money-bill-wave text-lg"></i>
                                  </div>
                              </div>
                              <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider 
mb-1">Today's Entry</p>
                              <h3 class="text-2xl font-black text-gray-950 dark:text-white">&#8377; <?php echo 
number_format($today_entry, 2); ?></h3>
                          </div>
                          <!-- Stat Card 4: Top Class -->
                          <div class="bg-white dark:bg-gray-900 rounded-2xl p-6 border border-gray-200/60 
dark:border-gray-800 shadow-sm backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-md">
                              <div class="flex items-center justify-between mb-4">
                                  <div class="w-10 h-10 bg-apricot text-white rounded-xl flex items-center 
justify-center shadow-md">
                                      <i class="fa-solid fa-award text-lg"></i>
                                  </div>
                              </div>
                              <p class="text-xs font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider 
mb-1">Top Class</p>
                              <h3 class="text-2xl font-black text-gray-950 dark:text-white"><?php echo 
htmlspecialchars($top_class); ?></h3>
                          </div>
                      </div>
  
                      <!-- Charts Area -->
>     <script>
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
  
              const { jsPDF } = window.jspdf;
              const doc = new jsPDF();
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
                      ['Total Collection', `&#8377; ${overviewReportData.totalCollection}`],
                      ['Total Students', overviewReportData.totalStudents],
                      ["Today's Entry", `&#8377; ${overviewReportData.todayEntry}`],
                      ['Top Class', overviewReportData.topClass || '-']
                  ],
                  styles: { fontSize: 10 },
                  headStyles: { fillColor: [76, 29, 149] }
              });
  
              const activityRows = overviewReportData.recentActivity.map(item => [
                  item.donor_name || '',
                  `&#8377; ${Number(item.amount || 0).toFixed(2)}`,
                  `${item.receiver_name || ''} (${item.class_name || ''})`,
                  item.created_at || ''
              ]);
  
              doc.autoTable({
                  startY: doc.lastAutoTable.finalY + 12,
                  theme: 'grid',
                  head: [['Donor', 'Amount', 'Receiver', 'Date']],
                  body: activityRows.length ? activityRows : [['No recent activity', '', '', '']],
                  styles: { fontSize: 9 },
                  headStyles: { fillColor: [139, 92, 246] }
              });
  
              doc.save('AL_MAHABAH_Dashboard_Report.pdf');
          }
  
          // Chart.js implementation
          document.addEventListener('DOMContentLoaded', function() {
                  new Chart(ctx, {
                      type: 'line',
                      data: {
                          labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                          datasets: [{
                              label: 'Collection Amount (&#8377;)',
                              data: [0, 0, 0, 0, 0, 0],
                              borderColor: '#2EA8E6',
                              backgroundColor: 'rgba(46, 168, 230, 0.1)',
                              borderWidth: 3,
                              fill: true,
                              tension: 0.4,
                              pointBackgroundColor: '#233B9A',
                              pointBorderColor: '#fff',
                              pointBorderWidth: 2,
                              pointRadius: 4,
                              pointHoverRadius: 6
                          }]
                      },
                      options: {
                          responsive: true,
                          plugins: {
                              legend: {
                                  display: false
                              }
                          },
                          scales: {
                              y: {
                                  beginAtZero: true,
                                  grid: {
                                      color: 'rgba(0, 0, 0, 0.05)',
                                      drawBorder: false
                                  }
                              },
                              x: {
                                  grid: {
                                      display: false,
                                      drawBorder: false
                                  }
                              }
                  new Chart(ctx, {
                      type: 'line',
                      data: {
                          labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                          datasets: [{
                              label: 'Collection Amount (&#8377;)',
                              data: [0, 0, 0, 0, 0, 0],
                              borderColor: '#2EA8E6',
                              backgroundColor: 'rgba(46, 168, 230, 0.1)',
                              borderWidth: 3,
                              fill: true,
                              tension: 0.4,
                              pointBackgroundColor: '#233B9A',
                              pointBorderColor: '#fff',
                              pointBorderWidth: 2,
                              pointRadius: 4,
                              pointHoverRadius: 6
                          }]
                      },
                      options: {
                          responsive: true,
                          plugins: {
                              legend: {
                                  display: false
                              }
                          },
                          scales: {
                              y: {
                                  beginAtZero: true,
                                  grid: {
                                      color: 'rgba(0, 0, 0, 0.05)',
                                      drawBorder: false
                                  }
                              },
                              x: {
                                  grid: {
                                      display: false,
                                      drawBorder: false
                                  }
                              }
                          }
                      }
                  });
              }
          });
          function verifyTabAdmin() {
              return {
                  stats: <?php echo isset($admin_verify_stats) ? json_encode($admin_verify_stats) : '{}'; ?>,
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
                                          <span class="text-xs bg-emerald-50 border border-emerald-200 
text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid 
fa-check-circle"></i> Verified</span>
                                          <button onclick="document.dispatchEvent(new 
CustomEvent('unverify-receipt-admin', {detail: {id: ${donationId}, btn: this}}))" class="text-xs bg-red-100 
text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid 
fa-xmark"></i></button>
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
  </body>
  </html>



<?php
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) && !isset($_SESSION['leader_logged_in'])) {
    die('Unauthorized access.');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('Invalid Receipt ID.');
}

$stmt = $conn->prepare("SELECT * FROM class_handovers WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    die('Receipt not found.');
}
$data = $result->fetch_assoc();

if (!isset($_SESSION['admin_logged_in'])) {
    if (isset($_SESSION['leader_logged_in']) && $_SESSION['leader_logged_in'] === true) {
        if ($data['class_name'] !== $_SESSION['leader_class']) {
            die('Unauthorized: This receipt belongs to another class.');
        }
    } else {
        die('Unauthorized access.');
    }
}

// Clean phone number for WhatsApp
$whatsapp_no = preg_replace('/[^0-9]/', '', $data['leader_phone']);
if (strlen($whatsapp_no) == 10) {
    $whatsapp_no = '91' . $whatsapp_no;
}

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
$receipt_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
$raw_wa_message = "Assalamu Alaikum *" . $data['leader_name'] . "*,\n\nWe have successfully received the AL MAHABBAH class collection from *" . $data['class_name'] . "* for the month of *" . $data['handover_month'] . "*.\n\n*Amount:* Rs." . number_format($data['amount']) . "\n*Receipt No:* " . $data['receipt_no'] . "\n*Date:* " . date('d M Y, h:i A', strtotime($data['created_at'])) . "\n\n*View & Download Receipt:* " . $receipt_url . "\n\nJazakallah Khair!\n- AL MAHABBAH & MARKAZ STUDENTS UNION";
$wa_message = urlencode($raw_wa_message);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - <?php echo htmlspecialchars($data['receipt_no']); ?></title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@700;800;900&display=swap" rel="stylesheet">
    <!-- html2pdf -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <!-- html2canvas -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .classic-font { font-family: 'Playfair Display', serif; }
        .receipt-wrapper { max-width: 800px; margin: 0 auto; }
        .receipt-card { background: white; border-radius: 24px; box-shadow: 0 20px 40px -10px rgba(0,0,0,0.05); position: relative; overflow: hidden; }
        .receipt-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 12px; background: linear-gradient(to right, #4f46e5, #ec4899, #f59e0b); }
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); opacity: 0.03; width: 80%; pointer-events: none; z-index: 0; }
        .receipt-pattern { position: absolute; inset: 0; background-image: radial-gradient(#e5e7eb 1px, transparent 1px); background-size: 24px 24px; opacity: 0.5; z-index: 0; }
        .content-z { position: relative; z-index: 10; }
        
        @media print {
            body { background: white; padding: 0; }
            .receipt-wrapper { max-width: 100%; padding: 0; }
            .receipt-card { box-shadow: none; border-radius: 0; }
            .receipt-card::before { display: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="text-gray-800">

    <!-- Action Buttons -->
    <div class="max-w-3xl mx-auto flex flex-wrap justify-center gap-4 mt-8 mb-4 no-print px-4">
        <button onclick="downloadPDF()" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl shadow-lg shadow-indigo-200 transition-all transform hover:-translate-y-1">
            <i class="fa-solid fa-download"></i> Download PDF
        </button>
        <button onclick="window.print()" class="flex items-center gap-2 bg-gray-800 hover:bg-black text-white font-bold py-3 px-6 rounded-xl shadow-lg shadow-gray-200 transition-all transform hover:-translate-y-1">
            <i class="fa-solid fa-print"></i> Print
        </button>
        <button onclick="shareReceiptToWhatsApp()" id="wa-share-btn" class="flex items-center gap-2 bg-emerald-500 hover:bg-emerald-600 text-white font-bold py-3 px-6 rounded-xl shadow-lg shadow-emerald-200 transition-all transform hover:-translate-y-1">
            <i class="fa-brands fa-whatsapp text-lg"></i> Share JPG to WhatsApp
        </button>
        <button onclick="window.close()" class="flex items-center gap-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 font-bold py-3 px-6 rounded-xl shadow transition-all">
            <i class="fa-solid fa-times"></i> Close
        </button>
    </div>

    <!-- Receipt Container -->
    <div class="receipt-wrapper px-4" id="receipt-content">
        <div class="receipt-card p-10 sm:p-14">
            <img src="favicon.png" alt="Watermark" class="watermark">
            <div class="receipt-pattern"></div>
            
            <div class="content-z">
                
                <!-- Logos & Header -->
                <div class="flex justify-between items-start mb-8">
                    <!-- Mahabbah -->
                    <div class="flex items-center w-1/2">
                        <img src="mahabba_malayalam.png" alt="Al Mahabbah Malayalam" onerror="this.style.display='none'" class="h-20 sm:h-24 object-contain">
                        <!-- Fallback if image isn't uploaded yet -->
                        <div class="fallback-text ml-3" style="display: none;">
                            <h1 class="text-xl sm:text-3xl font-black text-gray-900 tracking-tight leading-none mb-1">AL MAHABBAH</h1>
                            <p class="text-indigo-600 font-bold tracking-widest text-[10px] sm:text-xs uppercase">Connecting Hearts</p>
                        </div>
                        <script>
                            document.querySelector('img[src="mahabba_malayalam.png"]').onerror = function() {
                                this.style.display = 'none';
                                this.nextElementSibling.style.display = 'block';
                            };
                        </script>
                    </div>

                    <!-- Ihyaussunna -->
                    <div class="flex items-center justify-end gap-3 sm:gap-4 text-right w-1/2">
                        <div>
                            <h1 class="text-lg sm:text-2xl font-black text-gray-900 tracking-tight leading-none mb-1">IHYAUSSUNNA</h1>
                            <p class="text-emerald-600 font-bold tracking-widest text-[10px] sm:text-xs uppercase">Markaz Students Union</p>
                        </div>
                        <div class="w-16 h-16 sm:w-20 sm:h-20 bg-white rounded-2xl shadow-md p-1 border border-gray-50 flex items-center justify-center overflow-hidden shrink-0">
                            <!-- Try loading ihya_logo.png. Fallback to favicon.png if it doesn't exist yet -->
                            <img src="ihya_logo.png" alt="Ihyaussunna Logo" onerror="this.src='favicon.png'" class="w-full h-full object-contain rounded-xl">
                        </div>
                    </div>
                </div>
                
                <!-- Title -->
                <div class="text-center mb-10 border-b border-gray-100 pb-10">
                    <h2 class="text-2xl sm:text-3xl classic-font font-bold text-gray-900 uppercase tracking-[0.15em]">Official Receipt</h2>
                    <p class="text-xs sm:text-sm text-gray-500 font-bold mt-4 uppercase tracking-[0.3em]">Class Collection</p>
                </div>

                <!-- Receipt Details Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-10">
                    <div class="bg-gray-50/80 backdrop-blur-sm p-5 rounded-2xl border border-gray-100">
                        <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-1">Receipt Number</p>
                        <p class="text-xl font-black text-gray-900 font-mono"><?php echo htmlspecialchars($data['receipt_no']); ?></p>
                    </div>
                    <div class="bg-gray-50/80 backdrop-blur-sm p-5 rounded-2xl border border-gray-100 sm:text-right">
                        <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-1">Date & Time</p>
                        <p class="text-lg font-bold text-gray-900"><?php echo date('d M Y, h:i A', strtotime($data['created_at'])); ?></p>
                    </div>
                </div>

                <!-- Main Content -->
                <div class="bg-white rounded-3xl border border-gray-100 shadow-sm overflow-hidden mb-12 relative z-10">
                    <table class="w-full text-left border-collapse">
                        <tbody class="divide-y divide-gray-50">
                            <tr class="hover:bg-gray-50/50 transition">
                                <th class="py-5 px-6 w-1/3 text-gray-500 font-semibold text-sm uppercase tracking-wider">Class Name</th>
                                <td class="py-5 px-6 font-bold text-xl text-gray-900"><?php echo htmlspecialchars($data['class_name']); ?></td>
                            </tr>
                            <tr class="hover:bg-gray-50/50 transition bg-indigo-50/30">
                                <th class="py-5 px-6 text-gray-500 font-semibold text-sm uppercase tracking-wider">Collection Month</th>
                                <td class="py-5 px-6 font-black text-xl text-indigo-600"><?php echo htmlspecialchars($data['handover_month']); ?></td>
                            </tr>
                            <tr class="hover:bg-gray-50/50 transition">
                                <th class="py-5 px-6 text-gray-500 font-semibold text-sm uppercase tracking-wider">Handed Over By</th>
                                <td class="py-5 px-6">
                                    <div class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($data['leader_name']); ?></div>
                                    <div class="text-sm text-gray-500 font-medium mt-1"><i class="fa-solid fa-phone text-xs mr-1"></i> <?php echo htmlspecialchars($data['leader_phone']); ?></div>
                                </td>
                            </tr>
                            <tr class="hover:bg-gray-50/50 transition bg-emerald-50/30">
                                <th class="py-8 px-6 text-gray-500 font-semibold text-sm uppercase tracking-wider">Amount Received</th>
                                <td class="py-8 px-6">
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-2xl text-emerald-600 font-bold"><i class="fa-solid fa-indian-rupee-sign"></i></span>
                                        <span class="font-black text-4xl text-emerald-600 tracking-tight"><?php echo number_format($data['amount']); ?></span>
                                    </div>
                                </td>
                            </tr>
                            <tr class="hover:bg-gray-50/50 transition">
                                <th class="py-5 px-6 text-gray-500 font-semibold text-sm uppercase tracking-wider">Received By (Admin)</th>
                                <td class="py-5 px-6">
                                    <div class="inline-block bg-gray-100 px-3 py-1 rounded-full">
                                        <i class="fa-solid fa-user-shield text-indigo-600 text-xs mr-2"></i><span class="font-bold text-sm text-gray-800"><?php echo htmlspecialchars($data['admin_name']); ?></span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>


                <!-- Footer -->
                <div class="text-center mt-12 pt-6 border-t border-gray-100">
                    <p class="text-xs text-gray-400 font-medium tracking-wide">
                        <i class="fa-solid fa-shield-check mr-1 text-emerald-500"></i>
                        This is an electronically generated official receipt. No physical signature is required.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        function downloadPDF() {
            const element = document.getElementById('receipt-content');
            const opt = {
                margin: 0,
                filename: 'Handover_Receipt_<?php echo $data['receipt_no']; ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' }
            };
            
            // Add a temporary class to hide box shadows for better PDF rendering
            element.querySelector('.receipt-card').style.boxShadow = 'none';
            
            html2pdf().set(opt).from(element).save().then(() => {
                // Restore box shadow
                element.querySelector('.receipt-card').style.boxShadow = '';
            });
        }

        async function downloadJPG() {
            const btn = document.getElementById('download-jpg-btn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Generating...';
            btn.disabled = true;

            try {
                const element = document.getElementById('receipt-content');
                element.querySelector('.receipt-card').style.boxShadow = 'none';
                const canvas = await html2canvas(element, { scale: 2, useCORS: true });
                element.querySelector('.receipt-card').style.boxShadow = '';

                const link = document.createElement('a');
                link.download = 'Handover_Receipt_<?php echo $data['receipt_no']; ?>.jpg';
                link.href = canvas.toDataURL('image/jpeg', 0.9);
                link.click();
            } catch (err) {
                console.error(err);
                alert('Error generating JPG.');
            }
            btn.innerHTML = originalText;
            btn.disabled = false;
        }

        async function shareReceiptToWhatsApp() {
            const btn = document.getElementById('wa-share-btn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Generating...';
            btn.disabled = true;

            try {
                const textMsg = <?php echo json_encode($raw_wa_message); ?>;
                const element = document.getElementById('receipt-content');
                
                element.querySelector('.receipt-card').style.boxShadow = 'none';
                const canvas = await html2canvas(element, { scale: 2, useCORS: true });
                element.querySelector('.receipt-card').style.boxShadow = '';

                canvas.toBlob(async (blob) => {
                    const file = new File([blob], 'Handover_Receipt_<?php echo $data['receipt_no']; ?>.jpg', { type: 'image/jpeg' });
                    
                    if (navigator.canShare && navigator.canShare({ files: [file] })) {
                        try {
                            try { await navigator.clipboard.writeText(textMsg); } catch(e) {}
                            await navigator.share({
                                title: 'AL MAHABBAH Receipt',
                                files: [file]
                            });
                        } catch (err) {
                            console.log('Share canceled or failed', err);
                        }
                    } else {
                        const link = document.createElement('a');
                        link.download = 'Handover_Receipt_<?php echo $data['receipt_no']; ?>.jpg';
                        link.href = canvas.toDataURL('image/jpeg', 0.9);
                        link.click();
                        setTimeout(() => {
                            window.open(`https://wa.me/<?php echo $whatsapp_no; ?>?text=<?php echo $wa_message; ?>`, '_blank');
                        }, 1000);
                    }
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                }, 'image/jpeg', 0.9);
            } catch (err) {
                console.error(err);
                alert('Error generating receipt image.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }
    </script>
</body>
</html>

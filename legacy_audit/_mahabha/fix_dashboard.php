<?php
$file = 'dashboard-admin.php';
$content = file_get_contents($file);

// Fix PHP duplicate injection error
// Find the first occurrence of:
// $include_not_received = isset(<?php require_once 'config.php'; 
$badStr = "\$include_not_received = isset(<?php require_once 'config.php';";
$badStart = strpos($content, $badStr);

if ($badStart !== false) {
    // Find the NEXT ?> after $badStart
    $endPhp = strpos($content, "?>", $badStart);
    if ($endPhp !== false) {
        $cleanTop = substr($content, 0, $badStart);
        
        $injection = <<<'EOD'
// Variables for filtering Receivers / Campaigners
$include_not_received = isset($_GET['include_not_received']) && $_GET['include_not_received'] == '1';
$without_one_time = isset($_GET['without_one_time']) && $_GET['without_one_time'] == '1';
$status_condition = $include_not_received ? "1=1" : "d.status = 'Received'";
$onetime_condition = $without_one_time ? " AND d.donation_month NOT LIKE 'One Time%'" : "";

$class_collections = [];
$cc_query = $conn->query("
    SELECT r.class_name, 
           SUM(IF(d.is_verified = 1, d.amount, 0)) as verified_amount,
           (SELECT COALESCE(SUM(amount), 0) FROM class_handovers ch WHERE ch.class_name = r.class_name) as handed_over_amount
    FROM receivers r
    LEFT JOIN donations d ON r.id = d.receiver_id
    GROUP BY r.class_name
    ORDER BY r.class_name
");
if ($cc_query) {
    while($row = $cc_query->fetch_assoc()) {
        $class_collections[] = $row;
    }
}

$recent_handovers = [];
$rh_query = $conn->query("SELECT * FROM class_handovers ORDER BY created_at DESC LIMIT 10");
if ($rh_query) {
    while($row = $rh_query->fetch_assoc()) {
        $recent_handovers[] = $row;
    }
}
?>
EOD;

        $afterPhp = substr($content, $endPhp + 2); // skip ?>
        $content = $cleanTop . $injection . $afterPhp;
    }
}

// Fix the Javascript backticks and variables that were swallowed by Powershell
$badJsStart = "function unverifySingleReceipt(donationId, btnElement) {";
$badJsEnd = "tailwind.config = {";

$jsStart = strpos($content, $badJsStart);
$jsEnd = strpos($content, $badJsEnd);

if ($jsStart !== false && $jsEnd !== false) {
    $cleanBefore = substr($content, 0, $jsStart);
    $cleanAfter = substr($content, $jsEnd);
    
    $goodJs = <<<'EOD'
function unverifySingleReceipt(donationId, btnElement) {
            if(!confirm('Are you sure you want to unverify this receipt?')) return;
            const originalText = btnElement.innerHTML;
            btnElement.innerHTML = `<i class='fa-solid fa-spinner fa-spin'></i>`;
            btnElement.disabled = true;
            
            const fd = new FormData();
            fd.append('donation_id', donationId);
            fetch('api_unverify_collection.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if(d.success) {
                        btnElement.outerHTML = `<button @click="verifySingleReceipt(${donationId}, $event)" class="text-xs bg-emerald-500 text-white hover:bg-emerald-600 px-4 py-1.5 rounded font-bold transition flex items-center justify-center shadow-sm">Verify</button>`;
                    } else {
                        alert(d.message || 'Unverify failed');
                        btnElement.innerHTML = originalText;
                        btnElement.disabled = false;
                    }
                })
                .catch(() => {
                    alert('Error unverifying');
                    btnElement.innerHTML = originalText;
                    btnElement.disabled = false;
                });
        }
        
        EOD;
        
    $content = $cleanBefore . $goodJs . $cleanAfter;
}

file_put_contents($file, $content);
echo "Fixed!";
?>

<?php
require_once 'config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Save API Key Action
    if (isset($_POST['action']) && $_POST['action'] === 'save_key') {
        $api_key = $conn->real_escape_string(trim($_POST['api_key']));
        // Check if exists
        $check = $conn->query("SELECT id FROM app_settings WHERE key_name = 'gemini_api_key'");
        if ($check && $check->num_rows > 0) {
            $conn->query("UPDATE app_settings SET key_value = '$api_key' WHERE key_name = 'gemini_api_key'");
        } else {
            $conn->query("INSERT INTO app_settings (key_name, key_value) VALUES ('gemini_api_key', '$api_key')");
        }
        echo json_encode(['success' => true]);
        exit;
    }

    $message = trim($_POST['message'] ?? '');
    if (empty($message)) {
        echo json_encode(['success' => false, 'message' => 'Message is empty.']);
        exit;
    }

    // Check for API Key
    $api_key = "";
    $key_q = $conn->query("SELECT key_value FROM app_settings WHERE key_name = 'gemini_api_key'");
    if ($key_q && $key_q->num_rows > 0) {
        $api_key = trim($key_q->fetch_assoc()['key_value']);
    }

    $response = "";

    // General Stats Functions
    function getTotalCollection($conn) {
        $res = $conn->query("SELECT SUM(amount) as total FROM donations WHERE status = 'Received'");
        return $res->fetch_assoc()['total'] ?? 0;
    }
    function getTotalStudents($conn) {
        $res = $conn->query("SELECT COUNT(*) as total FROM receivers");
        return $res->fetch_assoc()['total'] ?? 0;
    }
    function getTodayEntry($conn) {
        $res = $conn->query("SELECT SUM(amount) as total FROM donations WHERE DATE(created_at) = CURDATE() AND status = 'Received'");
        return $res->fetch_assoc()['total'] ?? 0;
    }

    if (!empty($api_key)) {
        // ADVANCED LEVEL - GEMINI API INTEGRATION
        
        // Prepare context data
        $total_collection = getTotalCollection($conn);
        $total_students = getTotalStudents($conn);
        $today_entry = getTodayEntry($conn);

        // Prepare context data
        $total_collection = getTotalCollection($conn);
        $total_students = getTotalStudents($conn);
        $today_entry = getTodayEntry($conn);

        $context = "General Stats:\nTotal Collection: $total_collection\nTotal Students: $total_students\nToday's Collection: $today_entry\n\n";

        // Class Stats
        $context .= "Class Statistics:\n";
        $c_stats = $conn->query("SELECT r.class_name, COUNT(DISTINCT r.id) as students, SUM(d.amount) as total FROM receivers r LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received' GROUP BY r.class_name ORDER BY r.class_name");
        while($cr = $c_stats->fetch_assoc()) {
            $context .= "- {$cr['class_name']}: {$cr['students']} students, Total: INR " . ($cr['total']??0) . "\n";
        }
        $context .= "\n";

        // All Campaigners
        $context .= "All Campaigners Data:\n";
        $receivers_q = $conn->query("SELECT r.id, r.name, r.class_name, r.hn_number, SUM(d.amount) as total FROM receivers r LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received' GROUP BY r.id ORDER BY r.class_name, r.name");
        $not_started = [];
        while($r = $receivers_q->fetch_assoc()) {
            $amt = $r['total'] ?? 0;
            $hn = $r['hn_number'] ?: 'N/A';
            $context .= "- {$r['name']} (Class {$r['class_name']}, HN: {$hn}): INR {$amt}\n";
            if ($amt == 0) {
                $not_started[] = $r['name'] . " (" . $r['class_name'] . ")";
            }
        }
        $context .= "\n";

        $context .= "Students who have not started collection (0 INR):\n";
        if (count($not_started) > 0) {
            $context .= implode(", ", $not_started) . "\n";
        } else {
            $context .= "None.\n";
        }

        $system_prompt = "You are Al Mahabba AI, a helpful, polite, and smart assistant for a donation collection program. Answer the user's questions strictly based on the provided Data Context. Reply naturally in Malayalam ONLY. You now have access to ALL data. If asked about zero collection or who hasn't started, refer to 'Students who have not started collection'. Keep answers concise but accurate.\n\nData Context:\n$context";

        $data = [
            "contents" => [
                ["role" => "user", "parts" => [["text" => $system_prompt . "\n\nUser Question: " . $message]]]
            ],
            "generationConfig" => ["temperature" => 0.2]
        ];

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $api_key);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        
        $gemini_res = curl_exec($ch);
        curl_close($ch);
        
        $gemini_data = json_decode($gemini_res, true);
        
        if (isset($gemini_data['candidates'][0]['content']['parts'][0]['text'])) {
            $response = $gemini_data['candidates'][0]['content']['parts'][0]['text'];
        } else {
            // Error with API
            $response = "API Error: " . ($gemini_data['error']['message'] ?? 'Unknown Gemini Error');
        }

    } else {
        // FALLBACK - RULE BASED
        $msg_lower = strtolower($message);
        
        // 1. Dynamic Student Matching
        $receivers_q = $conn->query("SELECT id, name, class_name FROM receivers");
        $matched_student = null;
        $matched_student_name = "";
        if ($receivers_q) {
            while($r = $receivers_q->fetch_assoc()) {
                $r_name = strtolower(trim($r['name']));
                if (!empty($r_name) && strlen($r_name) > 2 && strpos($msg_lower, $r_name) !== false) {
                    $matched_student = $r;
                    $matched_student_name = $r['name'];
                    break;
                }
            }
        }

        // 2. Dynamic Class Matching
        $classes_q = $conn->query("SELECT DISTINCT class_name FROM receivers");
        $matched_class = null;
        if ($classes_q) {
            while($c = $classes_q->fetch_assoc()) {
                $c_name = strtolower(trim($c['class_name']));
                if (!empty($c_name) && strpos($msg_lower, $c_name) !== false) {
                    $matched_class = $c['class_name'];
                    break;
                }
            }
        }

        if ($matched_student) {
            $student_id = $matched_student['id'];
            $c_name = $matched_student['class_name'];
            $stats_q = $conn->query("SELECT COUNT(*) as donors, SUM(amount) as total FROM donations WHERE receiver_id = $student_id AND status = 'Received'");
            $stats = $stats_q->fetch_assoc();
            $total = $stats['total'] ? number_format($stats['total'], 2) : "0.00";
            $donors = $stats['donors'] ?? 0;
            
            $response = "{$matched_student_name} ({$c_name}) ഇതുവരെ &#8377;{$total} കളക്ഷൻ നേടിയിട്ടുണ്ട്. ആകെ {$donors} ആളുകളാണ് ഇവർ മുഖേന സംഭാവന നൽകിയത്.";
        } 
        elseif ($matched_class) {
            $class_esc = $conn->real_escape_string($matched_class);
            $c_stats = $conn->query("SELECT COUNT(DISTINCT r.id) as students, SUM(d.amount) as total FROM receivers r LEFT JOIN donations d ON r.id = d.receiver_id AND d.status = 'Received' WHERE r.class_name = '$class_esc'");
            $c_row = $c_stats->fetch_assoc();
            
            $total = $c_row['total'] ? number_format($c_row['total'], 2) : "0.00";
            $students = $c_row['students'] ?? 0;

            $response = "{$matched_class} ക്ലാസ്സിൽ ആകെ {$students} കുട്ടികളുണ്ട്. ഈ ക്ലാസ്സിൽ നിന്ന് ഇതുവരെ ആകെ &#8377;{$total} ലഭിച്ചിട്ടുണ്ട്.";
        } 
        else {
            if (strpos($msg_lower, 'total collection') !== false || strpos($msg_lower, 'total') !== false) {
                $response = "ഇതുവരെയുള്ള ആകെ കളക്ഷൻ &#8377;" . number_format(getTotalCollection($conn), 2) . " ആണ്.";
            } elseif (strpos($msg_lower, 'today') !== false || strpos($msg_lower, 'innu') !== false) {
                $response = "ഇന്നത്തെ ആകെ കളക്ഷൻ &#8377;" . number_format(getTodayEntry($conn), 2) . " ആണ്.";
            } elseif (strpos($msg_lower, 'students') !== false || strpos($msg_lower, 'kuttikal') !== false) {
                $response = "ആകെ " . getTotalStudents($conn) . " കുട്ടികൾ ആണ് നിലവിലുള്ളത്.";
            } else {
                $response = "ക്ഷമിക്കണം, എനിക്ക് അത് മനസ്സിലായില്ല. നിങ്ങൾക്ക് ഏതെങ്കിലും ക്ലാസ്സിന്റെ പേരോ (ഉദാ: NF3), കുട്ടിയുടെ പേരോ ചോദിക്കാവുന്നതാണ്.";
            }
        }
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'message' => $response,
            'created_at' => date('Y-m-d H:i:s'),
            'sender_type' => 'ai'
        ]
    ]);

} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>

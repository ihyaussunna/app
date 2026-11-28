<?php
$file = 'dashboard-receiver.php';
$content = file_get_contents($file);

$replacements = [
    'Received Amount (&#8377;) *' => '<p class="text-xs text-gray-500 mb-2 ml-font font-medium">ലഭിച്ച തുക നൽകുക</p>',
    'Donor Name *' => '<p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ പൂർണ്ണമായ പേര് നൽകുക</p>',
    'Phone Number *' => '<p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ ഫോൺ നമ്പർ നൽകുക</p>',
    'WhatsApp Number *' => '<p class="text-xs text-gray-500 ml-font font-medium mt-0.5">രസീത് അയക്കുന്നതിനുള്ള വാട്സാപ്പ് നമ്പർ</p>',
    'Address / Place *' => '<p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">വരിക്കാരന്റെ സ്ഥലം അല്ലെങ്കിൽ വീട്ടുപേര് നൽകുക</p>',
    'For Month *' => '<p class="text-xs text-gray-500 mb-1.5 ml-font font-medium">ഏത് മാസത്തെ വരിസംഖ്യയാണെന്ന് തിരഞ്ഞെടുക്കുക</p>',
    '<select x-model="selectedMonth" class="input-field bg-white mb-1" required>' => '<select x-model="selectedMonth" class="input-field bg-white mb-1" required>
                                            <option value="" disabled>Select Month</option>
                                            <option value="June">June</option>
                                            <option value="10 Months">10 Months</option>
                                            <option value="One Time Payment">One Time Payment</option>
                                            <option value="Custom">Custom Selection</option>
                                        </select>
                                        <p class="text-[11px] text-indigo/80 mb-2 ml-font font-medium"><i class="fa-solid fa-circle-info mr-1"></i> പ്രതിമാസ വരിസംഖ്യാ പ്ലാൻ തിരഞ്ഞെടുക്കാത്തവർക്ക് <span class="font-bold">One Time Payment</span> എന്ന ഓപ്ഷൻ തിരഞ്ഞെടുക്കാം.</p>',
    'Amount Status *' => '<p class="text-xs text-gray-500 mb-2.5 ml-font font-medium">തുക കൈപ്പറ്റിയോ എന്ന് രേഖപ്പെടുത്തുക</p>',
];

$lines = explode("\n", $content);
for ($i = 0; $i < count($lines); $i++) {
    foreach ($replacements as $search => $replacement) {
        if (strpos($lines[$i], $search) !== false) {
            // For the select box, we replace multiple lines, so we can just match a unique string
            if ($search === '<select x-model="selectedMonth" class="input-field bg-white mb-1" required>') {
                // The select box spans 6 lines, and the paragraph is on the 7th
                // Instead of doing this via line by line, let's just do a str_replace or preg_replace for the whole block.
                continue;
            }
            // For labels, the next line contains the ml-font paragraph
            if (isset($lines[$i+1]) && strpos($lines[$i+1], 'ml-font') !== false) {
                // Preserve leading whitespace
                preg_match('/^\s*/', $lines[$i+1], $matches);
                $lines[$i+1] = $matches[0] . $replacement;
            }
        }
    }
}

$content = implode("\n", $lines);

// For the One Time Payment paragraph:
$content = preg_replace(
    '/<select x-model="selectedMonth".*?<\/select>\s*<p class="[^"]*ml-font[^"]*">.*?<\/p>/s',
    '<select x-model="selectedMonth" class="input-field bg-white mb-1" required>
                                            <option value="" disabled>Select Month</option>
                                            <option value="June">June</option>
                                            <option value="10 Months">10 Months</option>
                                            <option value="One Time Payment">One Time Payment</option>
                                            <option value="Custom">Custom Selection</option>
                                        </select>
                                        <p class="text-[11px] text-indigo/80 mb-2 ml-font font-medium"><i class="fa-solid fa-circle-info mr-1"></i> പ്രതിമാസ വരിസംഖ്യാ പ്ലാൻ തിരഞ്ഞെടുക്കാത്തവർക്ക് <span class="font-bold">One Time Payment</span> എന്ന ഓപ്ഷൻ തിരഞ്ഞെടുക്കാം.</p>',
    $content
);

file_put_contents($file, $content);
echo "Fixed $file\n";
?>

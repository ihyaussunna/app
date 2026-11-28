$adminFile = 'dashboard-admin.php'
$classFile = 'dashboard-class.php'
$receiverFile = 'dashboard-receiver.php'
$tempTab = 'temp_tab.php'

function Get-TabBlock($file, $startMarker, $endMarker) {
    $content = Get-Content $file -Raw
    $startIndex = $content.IndexOf($startMarker)
    if ($startIndex -eq -1) { return $null }
    $endIndex = $content.IndexOf($endMarker, $startIndex)
    if ($endIndex -eq -1) { $endIndex = $content.Length }
    return $content.Substring($startIndex, $endIndex - $startIndex)
}

$adminContent = Get-Content $adminFile -Raw
$newTabs = ""

# 1. Class Dashboard (from dashboard-class)
$classDashboard = Get-TabBlock $classFile "<div x-show=`"currentTab === 'overview'`"" "<!-- RECEIVERS TAB -->"
if ($classDashboard) {
    $classDashboard = $classDashboard -replace "currentTab === 'overview'", "currentTab === 'class_dashboard'"
    $newTabs += "`n<!-- CLASS DASHBOARD TAB -->`n" + $classDashboard
}

# 2. Manage Campaigners (from dashboard-class)
$manageCampaigners = Get-TabBlock $classFile "<!-- RECEIVERS TAB -->" "<!-- CLASS RANKINGS TAB -->"
if ($manageCampaigners) {
    $manageCampaigners = $manageCampaigners -replace "currentTab === 'receivers'", "currentTab === 'manage_campaigners'"
    $newTabs += "`n" + $manageCampaigners
}

# 3. Class Collections (from temp_tab)
$classCollections = Get-TabBlock $tempTab "<!-- CLASS COLLECTIONS & HANDOVERS TAB -->" "<!-- JAVASCRIPT EXPORTS"
if ($classCollections) {
    $newTabs += "`n" + $classCollections
}

# 4. Class Rankings (from dashboard-class)
$classRankings = Get-TabBlock $classFile "<!-- CLASS RANKINGS TAB -->" "<!-- VERIFY PHYSICAL TAB -->"
if ($classRankings) {
    $newTabs += "`n" + $classRankings
}

# 5. Messages (from dashboard-receiver)
$messagesTab = Get-TabBlock $receiverFile "<!-- MESSAGES TAB -->" "<!-- SCRIPT SECTION -->"
if ($messagesTab) {
    $newTabs += "`n" + $messagesTab
}

# 6. AI Assistant
$aiAssistant = @"
                <!-- AI ASSISTANT TAB -->
                <div x-show="currentTab === 'ai_assistant'" x-transition style="display: none;" 
                     x-data="{ query: '', response: '', isGenerating: false, sendQuery() { 
                         if(!this.query.trim()) return;
                         this.isGenerating = true;
                         this.response = '';
                         const fd = new FormData();
                         fd.append('message', this.query);
                         fetch('api_ai_assistant.php', { method: 'POST', body: fd })
                         .then(r=>r.json())
                         .then(data => {
                             if(data.success) { this.response = data.data.message; }
                             else { this.response = 'Error: ' + data.message; }
                         })
                         .finally(() => { this.isGenerating = false; });
                     }}">
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Al Mahabba AI Assistant</h2>
                        <p class="text-sm text-gray-500">Ask questions about your data using AI.</p>
                    </div>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                        <div class="flex flex-col gap-4">
                            <textarea x-model="query" class="w-full border border-gray-200 rounded-xl p-4 focus:ring focus:ring-coral/20 focus:border-coral outline-none" rows="3" placeholder="Ask something (e.g. Total collection today?)"></textarea>
                            <button @click="sendQuery()" class="self-end bg-coral hover:bg-orange-600 text-white px-6 py-2 rounded-xl font-bold transition shadow-sm flex items-center gap-2">
                                <span x-show="!isGenerating">Ask AI</span>
                                <span x-show="isGenerating"><i class="fa-solid fa-spinner fa-spin"></i> Thinking...</span>
                            </button>
                        </div>
                        <div class="mt-6 p-4 rounded-xl border border-gray-100 bg-gray-50" x-show="response">
                            <div class="flex items-start gap-3">
                                <i class="fa-solid fa-robot text-coral text-xl mt-1"></i>
                                <div class="text-gray-800 text-sm whitespace-pre-wrap font-medium" x-text="response"></div>
                            </div>
                        </div>
                    </div>
                </div>
"@
$newTabs += "`n" + $aiAssistant

$insertPos = $adminContent.LastIndexOf("</main>")
if ($insertPos -gt -1) {
    $adminContent = $adminContent.Substring(0, $insertPos) + $newTabs + "`n" + $adminContent.Substring($insertPos)
    Set-Content $adminFile $adminContent -Encoding UTF8
    Write-Host "Tabs appended successfully! Size will increase."
} else {
    Write-Host "Could not find </main> marker in dashboard-admin.php"
}

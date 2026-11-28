$rec = [IO.File]::ReadAllText('dashboard-receiver.php', [System.Text.Encoding]::UTF8)

$rec = [System.Text.RegularExpressions.Regex]::Replace($rec, '(?s)<ol class="list-decimal pl-4 .*?</ol>', '<ol class="list-decimal pl-4 space-y-3 md:space-y-4 text-gray-700 text-sm md:text-lg leading-relaxed font-medium">
                        <li>പൊതുജനങ്ങളിൽ നിന്നും വരിക്കാരിൽ നിന്നും ശേഖരിക്കുന്ന തുക നിങ്ങളുടെ ബാങ്ക് അക്കൗണ്ടിലോ കൈകളിലോ പൂർണ്ണ ഉത്തരവാദിത്തത്തോടെ ഭദ്രമായി സൂക്ഷിക്കേണ്ടതാണ്.</li>
                        <li><strong>Advance Collection:</strong><br>താൽപര്യമുള്ള വരിക്കാരിൽ നിന്നും ഒന്നിലധികം മാസങ്ങളിലെ വരിസംഖ്യ ഒന്നിച്ചു (മുൻകൂറായി) കൈപ്പറ്റാവുന്നതാണ്.</li>
                        <li><strong>തുടർ ശേഖരണ സംവിധാനം:</strong><br>രണ്ടാം മാസം മുതൽ വരിക്കാരിൽ നിന്ന് വരിസംഖ്യ ശേഖരിക്കുന്നതിനായി പ്രത്യേക സമിതി പ്രവർത്തിക്കുന്നതാണ്. അതിനാൽ, തുക നേരിട്ട് ശേഖരിക്കുന്നതിൽ പ്രയാസം നേരിടുന്ന വിദ്യാർത്ഥികൾ ഇതുസംബന്ധിച്ച് ആശങ്കപ്പെടേണ്ടതില്ല.</li>
                    </ol>')

$rec = [System.Text.RegularExpressions.Regex]::Replace($rec, '(?s)const text = `.*?`;', 'const text = `ജസാക്കല്ലാഹു ഖൈർ..
അൽ-മഹബ്ബ കുടുംബത്തിന്റെ
ഭാഗമായതിന് ഹൃദയം നിറഞ്ഞ നന്ദി.

അനേകായിരം വിദ്യാർത്ഥി സ്വപ്നങ്ങൾക്ക് വേണ്ടി നിങ്ങൾ നൽകിയ ഈ നിലയ്ക്കാത്ത നന്മയ്ക്ക് പതിൻമടങ്ങ് പ്രതിഫലങ്ങൾ പടച്ചോൻ പകരം നൽകട്ടെ..
ആമീൻ

സംഭാവന റസീപ്റ്റ് (${data.receipt_no || ''})
ഇതിനോടൊപ്പം നൽകുന്നു`;')

$rec = [System.Text.RegularExpressions.Regex]::Replace($rec, '(?s)alert\(".*?(Image|o).*?\\n\\n.*?"\);', 'alert("ഓ. ഇമേജ് കോപ്പി ചെയ്യാൻ സാധിച്ചില്ല!\n\nദയവായി ഡൗൺലോഡ് ബട്ടൺ ക്ലിക്ക് ചെയ്തു ഡൗൺലോഡ് ചെയ്യുകയോ അല്ലെങ്കിൽ ആ ഫോണിൽ Long Press ചെയ്തു Copy/Paste ചെയ്യുകയോ ചെയ്യുക.");')

$rec = [System.Text.RegularExpressions.Regex]::Replace($rec, '(?s)// alert\(".*?"\);', '// alert("ഇമേജ് കോപ്പി ചെയ്തിട്ടുണ്ട്. വാട്സ്ആപ്പിൽ പോയി Paste ചെയ്യുക.");')

[IO.File]::WriteAllText('dashboard-receiver.php', $rec, [System.Text.Encoding]::UTF8)

$adm = [IO.File]::ReadAllText('dashboard-admin.php', [System.Text.Encoding]::UTF8)

$adm = [System.Text.RegularExpressions.Regex]::Replace($adm, "(?s)chatHistory: \[{sender: 'ai', text: '.*?'\}\],", "chatHistory: [{sender: 'ai', text: 'നമസ്കാരം! ഞാൻ അൽ മഹബ്ബ AI അസിസ്റ്റന്റ്. നിങ്ങൾക്ക് എന്നോട് എന്ത് വേണമെങ്കിലും ചോദിക്കാം. (ഉദാഹരണത്തിന്: total collection, top class, today entry, total students) ചോദിക്കാവുന്നതാണ്.'}],")

$adm = [System.Text.RegularExpressions.Regex]::Replace($adm, "(?s)this\.chatHistory\.push\(\{sender: 'ai', text: 'Gemini API Key.*?'\}\);", "this.chatHistory.push({sender: 'ai', text: 'Gemini API Key നൽകിയിട്ടില്ല! ഡെവലപ്പർ സെറ്റിങ്സിൽ പോയി API Key നൽകുക. എങ്കിൽ മാത്രമേ എനിക്ക് കൂടുതൽ കാര്യങ്ങൾ പറയാൻ സാധിക്കുകയുള്ളു.'});")

$adm = [System.Text.RegularExpressions.Regex]::Replace($adm, "(?s)this\.chatHistory\.push\(\{sender: 'ai', text: '.*?(?:|Total|Collection).*?'\}\);", "this.chatHistory.push({sender: 'ai', text: 'ക്ഷമിക്കണം, എനിക്ക് അത് മനസ്സിലായില്ല. കൂടുതൽ വിവരങ്ങൾ ചോദിക്കാവുന്നതാണ്.'});")

$adm = [System.Text.RegularExpressions.Regex]::Replace($adm, "(?s)placeholder=`.*?`", "placeholder=`ടോട്ടൽ കളക്ഷൻ എത്രയാണ്? / top class?`")

[IO.File]::WriteAllText('dashboard-admin.php', $adm, [System.Text.Encoding]::UTF8)

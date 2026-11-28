import json

path = r'C:\Users\MSI PC\.gemini\antigravity\brain\79cde7bc-dcc0-45c6-82e3-4d01cfccd36c\.system_generated\logs\transcript.jsonl'
with open(path, 'r', encoding='utf-8') as f:
    for line in f:
        try:
            data = json.loads(line.strip())
            # Search for TOOL_RESPONSE
            if data.get('type') == 'TOOL_RESPONSE' or 'response' in data:
                pass # the format might be different
            # Print keys to understand structure
            # Let's just search for 'dashboard-admin.php' in the string representation
            if 'dashboard-admin.php' in line:
                if 'output' in line and 'view_file' in line:
                    print("Found view_file output at step:", data.get('step_index'))
                    # try to extract output
                    if 'response' in data:
                        if 'output' in data['response']:
                            print(data['response']['output'][:200])
        except Exception as e:
            pass

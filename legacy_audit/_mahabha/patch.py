import sys

with open('dashboard-admin.php', 'r', encoding='utf-8') as f:
    content = f.read()

# Replace 1
old1 = '''<div class="w-full md:w-1/2 flex flex-col items-end gap-3 flex-1">
                        <select x-model="filter" class="w-full md:w-auto px-3 sm:px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-indigo/50">
                            <option value="all">All Campaigners</option>
                            <option value="started">Started Campaigners</option>
                            <option value="not_started">Not Started Campaigners</option>
                            <option value="target_completed">Target Completed (2+ Donors)</option>
                            <option value="not_target_completed">Not Target Completed (< 2 Donors)</option>
                        </select>
                        <div class="flex flex-col sm:flex-row gap-2 w-full justify-end">'''
                        
new1 = '''<div class="w-full md:w-1/2 flex flex-col items-end gap-3 flex-1">
                        <div class="flex flex-col sm:flex-row gap-2 w-full justify-end">
                            <select x-model="classFilter" class="w-full md:w-auto px-3 sm:px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-indigo/50">
                                <option value="All Classes">All Classes</option>
                                <?php foreach( as \): ?>
                                <option value="<?php echo htmlspecialchars(\); ?>"><?php echo htmlspecialchars(\); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select x-model="filter" class="w-full md:w-auto px-3 sm:px-4 py-2 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-indigo/50">
                                <option value="all">All Campaigners</option>
                                <option value="started">Started Campaigners</option>
                                <option value="not_started">Not Started Campaigners</option>
                                <option value="target_completed">Target Completed (2+ Donors)</option>
                                <option value="not_target_completed">Not Target Completed (< 2 Donors)</option>
                            </select>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-2 w-full justify-end">'''

if old1 in content:
    content = content.replace(old1, new1)
else:
    print("Replace 1 failed")
    sys.exit(1)

# Replace 2
old2 = '''<td class="py-3 px-3 sm:py-4 sm:px-6 font-bold text-gray-900">
                                            <div x-text="r.name" class="break-words"></div>
                                            <!-- Mobile specific info -->'''
new2 = '''<td class="py-3 px-3 sm:py-4 sm:px-6 font-bold text-gray-900">
                                            <div x-text="r.name" class="break-words"></div>
                                            <div class="text-[11px] text-gray-500 font-semibold mt-0.5" x-text="r.class_name"></div>
                                            <!-- Mobile specific info -->'''

if old2 in content:
    content = content.replace(old2, new2)
else:
    print("Replace 2 failed")
    sys.exit(1)

# Replace 3
old3 = '''Alpine.data('receiversData', () => ({
                filter: 'all',
                allCampaigners: <?php echo json_encode(); ?>,'''
new3 = '''Alpine.data('receiversData', () => ({
                filter: 'all',
                classFilter: 'All Classes',
                allCampaigners: <?php echo json_encode(); ?>,'''

if old3 in content:
    content = content.replace(old3, new3)
else:
    print("Replace 3 failed")
    sys.exit(1)

# Replace 4
old4 = '''get filteredCampaigners() {
                    return this.allCampaigners.filter(r => {
                        if(this.filter === 'all') return true;
                        if(this.filter === 'started') return r.donors > 0;
                        if(this.filter === 'not_started') return r.donors == 0;
                        if(this.filter === 'target_completed') return r.donors >= 2;
                        if(this.filter === 'not_target_completed') return r.donors < 2;
                        return true;
                    });
                },'''

new4 = '''get filteredCampaigners() {
                    let filtered = this.allCampaigners.filter(r => {
                        if(this.classFilter !== 'All Classes' && r.class_name !== this.classFilter) return false;
                        if(this.filter === 'all') return true;
                        if(this.filter === 'started') return r.donors > 0;
                        if(this.filter === 'not_started') return r.donors == 0;
                        if(this.filter === 'target_completed') return r.donors >= 2;
                        if(this.filter === 'not_target_completed') return r.donors < 2;
                        return true;
                    });
                    
                    return filtered.sort((a, b) => {
                        let aHn = parseInt(a.hn_number) || 0;
                        let bHn = parseInt(b.hn_number) || 0;
                        return aHn - bHn;
                    });
                },'''

if old4 in content:
    content = content.replace(old4, new4)
else:
    print("Replace 4 failed")
    sys.exit(1)

with open('dashboard-admin.php', 'w', encoding='utf-8') as f:
    f.write(content)

print("Patch applied successfully")

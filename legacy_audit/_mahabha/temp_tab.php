                <!-- VERIFY COLLECTION TAB -->
                <div x-show="currentTab === 'verify'" x-transition style="display: none;"
                     x-data="verifyTab()">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 mb-6 min-w-0">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-900">Verify Physical Collections</h2>
                            <p class="text-sm text-gray-500">Approve amounts received directly from receivers' hands.</p>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                            <select x-model="selectedClass" class="text-sm border-gray-200 rounded-lg text-gray-600 bg-white px-3 py-2.5 outline-none border w-full sm:w-48 shadow-sm">
                                <option>All Classes</option>
                                <?php foreach($classes as $c): ?>
                                <option><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="relative w-full sm:w-64">
                                <i class="fa-solid fa-search absolute left-3 top-3.5 text-gray-400 text-sm"></i>
                                <input type="text" x-model="searchQuery" placeholder="Search campaigner, HN..." class="w-full pl-9 pr-4 py-2.5 text-sm border border-gray-200 rounded-lg outline-none shadow-sm">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <?php
                        $campaigners_q = $conn->query("
                            SELECT r.id, r.name, r.class_name, r.hn_number,
                                   COALESCE(SUM(d.amount), 0) AS total_collected,
                                   COUNT(d.id) AS total_donors,
                                   SUM(CASE WHEN d.is_verified = 1 THEN 1 ELSE 0 END) AS verified_donors
                            FROM receivers r
                            LEFT JOIN donations d ON r.id = d.receiver_id
                            GROUP BY r.id
                            ORDER BY r.class_name, CAST(r.hn_number AS UNSIGNED), r.hn_number
                        ");
                        if ($campaigners_q && $campaigners_q->num_rows > 0):
                            while($c = $campaigners_q->fetch_assoc()):
                                $percent = $c['total_donors'] > 0 ? ($c['verified_donors'] / $c['total_donors']) * 100 : 0;
                                $colorClass = $percent == 100 ? 'bg-green-500' : ($percent >= 50 ? 'bg-yellow-400' : 'bg-red-500');
                        ?>
                        <div x-show="(selectedClass === 'All Classes' || selectedClass === '<?php echo addslashes($c['class_name']); ?>') && (searchQuery === '' || $el.dataset.searchname.includes(searchQuery.toLowerCase()))" data-searchname="<?php echo strtolower(htmlspecialchars($c['name'].' '.$c['hn_number'].' '.$c['class_name'])); ?>" x-data="{ expanded: false }" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                            <div @click="expanded = !expanded" class="p-4 flex flex-col sm:flex-row sm:items-center justify-between cursor-pointer hover:bg-gray-50 transition gap-4">
                                <div class="flex-1">
                                    <h3 class="font-bold text-gray-900 text-lg flex items-center flex-wrap gap-2">
                                        <?php echo htmlspecialchars($c['name']); ?> 
                                        <span class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded font-bold">HN: <?php echo htmlspecialchars($c['hn_number']); ?></span>
                                        <span class="text-xs bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded font-bold border border-indigo-100"><?php echo htmlspecialchars($c['class_name']); ?></span>
                                    </h3>
                                    <div class="text-sm text-gray-500 mt-1">Total Collected: <span class="font-bold text-green-600">&#8377;<?php echo number_format($c['total_collected'], 2); ?></span></div>
                                </div>
                                <div class="flex items-center gap-4 w-full sm:w-auto justify-between sm:justify-end">
                                    <div class="text-right">
                                        <div class="text-[11px] font-bold text-gray-700 mb-1.5"><?php echo $c['verified_donors']; ?> / <?php echo $c['total_donors']; ?> Verified</div>
                                        <div class="w-24 sm:w-32 bg-gray-200 rounded-full h-2 shadow-inner">
                                            <div class="<?php echo $colorClass; ?> h-2 rounded-full transition-all duration-500" style="width: <?php echo $percent; ?>%"></div>
                                        </div>
                                    </div>
                                    <i class="fa-solid fa-chevron-down text-gray-400 transition-transform" :class="expanded ? 'rotate-180' : ''"></i>
                                </div>
                            </div>
                            
                            <!-- Expanded Receipts List -->
                            <div x-show="expanded" x-collapse class="border-t border-gray-100 bg-gray-50/50 p-4" style="display: none;">
                                <?php
                                $receipts_q = $conn->query("SELECT * FROM donations WHERE receiver_id = " . (int)$c['id'] . " ORDER BY id DESC");
                                if ($receipts_q && $receipts_q->num_rows > 0):
                                    echo '<div class="space-y-3">';
                                    while($r = $receipts_q->fetch_assoc()):
                                ?>
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between bg-white p-3 rounded-lg border border-gray-200 shadow-sm gap-3">
                                    <div class="flex-1 min-w-0">
                                        <div class="font-bold text-gray-800 text-sm truncate"><?php echo htmlspecialchars($r['donor_name']); ?></div>
                                        <div class="text-xs text-gray-500 mt-1 flex flex-wrap gap-2">
                                            <span class="font-bold text-green-600">&#8377;<?php echo number_format($r['amount']); ?></span>
                                            <span>&bull;</span>
                                            <span><?php echo date('d M Y', strtotime($r['donation_date'])); ?></span>
                                        </div>
                                    </div>
                                    <div class="flex gap-2">
                                        <button @click="viewReceipt(<?php echo htmlspecialchars(json_encode([
                                            'donor_name' => $r['donor_name'],
                                            'amount' => $r['amount'],
                                            'date' => $r['donation_date'],
                                            'receipt_no' => $r['receipt_no'],
                                            'month' => $r['donation_month'],
                                            'plan' => $r['month_plan'] ?? 'N/A',
                                            'status' => $r['status'] ?? 'Received'
                                        ])); ?>)" class="text-xs bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 px-3 py-1.5 rounded font-bold transition flex items-center justify-center gap-1"><i class="fa-solid fa-eye"></i> View</button>
                                        
                                        <?php if($r['is_verified'] == 0): ?>
                                        <button @click="verifySingleReceipt(<?php echo $r['id']; ?>, 'verify', $event)" class="text-xs bg-emerald-500 text-white hover:bg-emerald-600 px-4 py-1.5 rounded font-bold transition flex items-center justify-center shadow-sm">Verify</button>
                                        <?php else: ?>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                            <button @click="verifySingleReceipt(<?php echo $r['id']; ?>, 'unverify', $event)" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php 
                                    endwhile;
                                    echo '</div>';
                                else:
                                ?>
                                <div class="text-sm text-gray-500 text-center py-6 bg-white rounded-lg border border-gray-100 shadow-sm"><i class="fa-solid fa-receipt text-2xl text-gray-300 mb-2 block"></i>No receipts found.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; else: ?>
                        <div class="text-center py-8 bg-white rounded-xl border border-gray-100">
                            <i class="fa-solid fa-users-slash text-4xl text-gray-300 mb-3"></i>
                            <p class="text-gray-500 font-medium">No campaigners found.</p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Receipt Modal -->
                    <div x-show="viewModalOpen" class="fixed inset-0 z-[100] bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" x-transition>
                        <div @click.away="viewModalOpen = false" class="bg-white rounded-2xl w-full max-w-[90%] sm:max-w-sm mx-auto overflow-hidden shadow-2xl relative">
                            <div class="bg-indigo-600 p-4 text-center text-white">
                                <h3 class="font-bold text-lg"><i class="fa-solid fa-receipt mr-2"></i>Receipt Details</h3>
                                <button @click="viewModalOpen = false" class="absolute top-4 right-4 text-white/80 hover:text-white transition"><i class="fa-solid fa-xmark text-xl"></i></button>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Receipt No</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.receipt_no"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Donor Name</span>
                                    <span class="font-bold text-gray-800 text-sm text-right" x-text="receiptData.donor_name"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Amount</span>
                                    <span class="font-black text-green-600 text-lg">&#8377;<span x-text="receiptData.amount"></span></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Date</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.date"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Plan</span>
                                    <span class="font-bold text-gray-800 text-sm" x-text="receiptData.plan || 'N/A'"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Month</span>
                                    <span class="font-bold text-indigo-600 text-sm bg-indigo-50 px-2 py-0.5 rounded text-right" x-text="receiptData.month"></span>
                                </div>
                                <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-3">
                                    <span class="text-xs font-bold text-gray-400 uppercase">Status</span>
                                    <span class="font-bold text-sm px-2 py-0.5 rounded text-right" 
                                          :class="receiptData.status === 'Received' ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'" 
                                          x-text="receiptData.status"></span>
                                </div>
                                <button @click="viewModalOpen = false" class="w-full mt-4 bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 rounded-xl transition shadow-sm">Close Window</button>
                            </div>
                        </div>
                    </div>
                </div>

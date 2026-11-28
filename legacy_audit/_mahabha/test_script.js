                                        endwhile;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="6" class="py-12 text-center text-gray-500">
                                            <i class="fa-solid fa-folder-open text-4xl mb-3 text-gray-300"></i>
                                            <p>No class statistical data to show.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- CLASS DASHBOARD TAB -->
                <div x-show="currentTab === 'class_dashboard'" x-transition style="display: none;">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-2xl font-bold text-gray-900">Class Dashboard</h2>
                    </div>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 text-center">
                        <i class="fa-solid fa-eye-slash text-4xl text-gray-300 mb-3 block"></i>
                        <h3 class="text-lg font-bold text-gray-700">Data Viewing Disabled</h3>
                        <p class="text-gray-500 mt-2">Data viewing is not available in the Class Dashboard section from Admin side.</p>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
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
                    ['Total Collection', `â‚¹ ${overviewReportData.totalCollection}`],
                    ['Total Students', overviewReportData.totalStudents],
                    ["Today's Entry", `â‚¹ ${overviewReportData.todayEntry}`],
                    ['Top Class', overviewReportData.topClass || '-']
                ],
                styles: { fontSize: 10 },
                headStyles: { fillColor: [76, 29, 149] }
            });

            const activityRows = overviewReportData.recentActivity.map(item => [
                item.donor_name || '',
                `â‚¹ ${Number(item.amount || 0).toFixed(2)}`,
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
                            label: 'Collection Amount (â‚¹)',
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
                            label: 'Collection Amount (â‚¹)',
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
                                        <span class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-700 px-3 py-1.5 rounded font-bold flex items-center justify-center gap-1"><i class="fa-solid fa-check-circle"></i> Verified</span>
                                        <button onclick="document.dispatchEvent(new CustomEvent('unverify-receipt-admin', {detail: {id: ${donationId}, btn: this}}))" class="text-xs bg-red-100 text-red-600 hover:bg-red-200 px-2 py-1.5 rounded font-bold transition" title="Unverify"><i class="fa-solid fa-xmark"></i></button>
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

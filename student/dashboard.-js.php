// Chart data from PHP
        const chartData = <?php echo $chart_data_json; ?>;
        
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Attendance Doughnut Chart
            const attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
            const attendanceChart = new Chart(attendanceCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Present', 'Absent', 'Late', 'Excused'],
                    datasets: [{
                        data: [
                            <?php echo $attendance['present']; ?>,
                            <?php echo $attendance['absent']; ?>,
                            <?php echo $attendance['late']; ?>,
                            <?php echo $attendance['excused']; ?>
                        ],
                        backgroundColor: [
                            '#4cc9f0',
                            '#f72585',
                            '#ffd166',
                            '#7209b7'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    cutout: '70%',
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.label || '';
                                    const value = context.raw || 0;
                                    const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                    const percentage = Math.round((value / total) * 100);
                                    return `${label}: ${value} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
            
            <?php if (!empty($semester_data_chart['labels'])): ?>
            // Semester Performance Bar Chart
            const semesterCtx = document.getElementById('semesterChart').getContext('2d');
            const semesterChart = new Chart(semesterCtx, {
                type: 'bar',
                data: {
                    labels: chartData.semester_data.labels,
                    datasets: [
                        {
                            label: 'Semester Average',
                            data: chartData.semester_data.averages,
                            backgroundColor: 'rgba(67, 97, 238, 0.7)',
                            borderColor: 'rgba(67, 97, 238, 1)',
                            borderWidth: 2,
                            borderRadius: 5,
                            order: 1
                        },
                        {
                            label: 'Class Rank',
                            data: chartData.semester_data.ranks,
                            type: 'line',
                            borderColor: 'rgba(242, 37, 133, 1)',
                            backgroundColor: 'rgba(242, 37, 133, 0.1)',
                            borderWidth: 3,
                            pointRadius: 6,
                            pointBackgroundColor: 'rgba(242, 37, 133, 1)',
                            pointBorderColor: '#fff',
                            pointBorderWidth: 2,
                            tension: 0.3,
                            order: 0,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            max: 100,
                            title: {
                                display: true,
                                text: 'Average Score'
                            },
                            grid: {
                                drawBorder: false
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            reverse: true,
                            min: 1,
                            title: {
                                display: true,
                                text: 'Rank Position'
                            },
                            grid: {
                                drawOnChartArea: false,
                            },
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    if (label) {
                                        label += ': ';
                                    }
                                    if (context.datasetIndex === 0) {
                                        label += context.parsed.y + ' points';
                                    } else {
                                        if (context.parsed.y === null) {
                                            label += 'Not Ranked';
                                        } else {
                                            label += '# ' + context.parsed.y;
                                        }
                                    }
                                    return label;
                                }
                            }
                        }
                    }
                }
            });
            <?php endif; ?>
            
            <?php if (!empty($yearly_chart_data['labels'])): ?>
            // Yearly Performance Line Chart
            const yearlyCtx = document.getElementById('yearlyChart').getContext('2d');
            const yearlyChart = new Chart(yearlyCtx, {
                type: 'line',
                data: {
                    labels: chartData.yearly_data.labels,
                    datasets: [{
                        label: 'Yearly Average',
                        data: chartData.yearly_data.averages,
                        borderColor: 'rgba(76, 201, 240, 1)',
                        backgroundColor: 'rgba(76, 201, 240, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 6,
                        pointBackgroundColor: 'rgba(76, 201, 240, 1)',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        x: {
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            max: 100,
                            title: {
                                display: true,
                                text: 'Average Score'
                            },
                            grid: {
                                drawBorder: false
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    }
                }
            });
            <?php endif; ?>
            
            // Initialize tab functionality
            const triggerTabList = document.querySelectorAll('#semesterTab button');
            triggerTabList.forEach(triggerEl => {
                const tabTrigger = new bootstrap.Tab(triggerEl);
                triggerEl.addEventListener('click', event => {
                    event.preventDefault();
                    tabTrigger.show();
                });
            });
        });
/**
 * Frontend JavaScript cho Plugin Thi Online
 * Version: 1.0.0
 */

(function($) {
    'use strict';

    // ==================== UTILITY FUNCTIONS ====================
    
    /**
     * Show notification
     */
    function showNotification(message, type = 'success') {
        const notification = $('<div>')
            .addClass('notification ' + type)
            .text(message)
            .appendTo('body');
        
        setTimeout(() => notification.remove(), 3000);
    }

    /**
     * Format time (seconds to MM:SS)
     */
    function formatTime(seconds) {
        const mins = Math.floor(seconds / 60);
        const secs = seconds % 60;
        return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }

    /**
     * Save to localStorage safely
     */
    function saveToStorage(key, value) {
        try {
            localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch (e) {
            console.error('Storage error:', e);
            return false;
        }
    }

    /**
     * Get from localStorage safely
     */
    function getFromStorage(key) {
        try {
            const item = localStorage.getItem(key);
            return item ? JSON.parse(item) : null;
        } catch (e) {
            console.error('Storage error:', e);
            return null;
        }
    }

    /**
     * Remove from localStorage
     */
    function removeFromStorage(key) {
        try {
            localStorage.removeItem(key);
        } catch (e) {
            console.error('Storage error:', e);
        }
    }

    // ==================== EXAM LIST PAGE ====================
    
    if ($('.exam-list-wrapper').length) {
        // Smooth scroll to exams
        $('.subject-card').on('click', function(e) {
            e.preventDefault();
            const href = $(this).attr('href');
            window.location.href = href;
        });

        // Filter animation
        $('.exam-filter-form').on('submit', function() {
            $(this).find('button[type="submit"]').prop('disabled', true).text('Đang lọc...');
        });

        // Card hover effect
        $('.exam-card, .subject-card').hover(
            function() { $(this).css('transform', 'translateY(-5px)'); },
            function() { $(this).css('transform', 'translateY(0)'); }
        );
    }

    // ==================== EXAM DETAIL PAGE ====================
    
    if ($('.exam-detail-wrapper').length) {
        // Smooth scroll to results
        if (window.location.hash === '#results') {
            $('html, body').animate({
                scrollTop: $('.exam-results-column').offset().top - 100
            }, 500);
        }

        // Copy exam link
        if ($('.copy-link-btn').length) {
            $('.copy-link-btn').on('click', function(e) {
                e.preventDefault();
                const link = window.location.href;
                
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(link).then(() => {
                        showNotification('Đã copy link đề thi!', 'success');
                    });
                } else {
                    // Fallback
                    const textarea = $('<textarea>').val(link).appendTo('body').select();
                    document.execCommand('copy');
                    textarea.remove();
                    showNotification('Đã copy link đề thi!', 'success');
                }
            });
        }

        // Result card animation
        $('.result-item').each(function(index) {
            $(this).css({
                'opacity': '0',
                'transform': 'translateY(20px)'
            }).delay(index * 100).animate({
                'opacity': '1'
            }, 500);
            
            setTimeout(() => {
                $(this).css('transform', 'translateY(0)');
            }, index * 100);
        });
    }

    // ==================== EXAM TEST PAGE ====================
    
    if ($('.exam-test-wrapper').length) {
        const examApp = {
            examId: $('#exam-test-app').data('exam-id'),
            answers: {},
            startTime: new Date(),
            
            init: function() {
                this.loadSavedAnswers();
                this.setupEventListeners();
                this.startAutoSave();
                this.preventAccidentalLeave();
            },

            loadSavedAnswers: function() {
                const saved = getFromStorage('exam_' + this.examId + '_answers');
                if (saved) {
                    this.answers = saved;
                    this.restoreAnswers();
                    showNotification('Đã khôi phục câu trả lời đã lưu', 'info');
                }
            },

            restoreAnswers: function() {
                Object.entries(this.answers).forEach(([qId, answer]) => {
                    const card = $(`.question-card[data-question-id="${qId}"]`);
                    
                    if (Array.isArray(answer)) {
                        // Multiple choice
                        answer.forEach(val => {
                            card.find(`input[type="checkbox"][value="${val}"]`).prop('checked', true);
                        });
                    } else {
                        // Single choice or text
                        const input = card.find(`input[type="radio"][value="${answer}"]`);
                        const textarea = card.find('textarea');
                        
                        if (input.length) {
                            input.prop('checked', true);
                        } else if (textarea.length) {
                            textarea.val(answer);
                        }
                    }
                });
            },

            setupEventListeners: function() {
                const self = this;
                
                // Track all input changes
                $('.question-card').on('change', 'input, textarea', function() {
                    self.collectCurrentAnswers();
                    self.updateProgress();
                });

                // Manual save button
                $(document).on('click', '[data-action="save"]', function(e) {
                    e.preventDefault();
                    self.saveAnswers();
                    showNotification('Đã lưu câu trả lời', 'success');
                });
            },

            collectCurrentAnswers: function() {
                const self = this;
                
                $('.question-card').each(function() {
                    const qId = $(this).data('question-id');
                    const radios = $(this).find('input[type="radio"]:checked');
                    const checkboxes = $(this).find('input[type="checkbox"]:checked');
                    const textarea = $(this).find('textarea');
                    
                    if (radios.length) {
                        self.answers[qId] = radios.val();
                    } else if (checkboxes.length) {
                        self.answers[qId] = checkboxes.map(function() {
                            return $(this).val();
                        }).get();
                    } else if (textarea.length && textarea.val().trim()) {
                        self.answers[qId] = textarea.val();
                    }
                });
            },

            saveAnswers: function() {
                this.collectCurrentAnswers();
                saveToStorage('exam_' + this.examId + '_answers', this.answers);
            },

            startAutoSave: function() {
                const self = this;
                setInterval(() => {
                    self.saveAnswers();
                }, 30000); // Auto-save every 30 seconds
            },

            updateProgress: function() {
                const total = $('.question-card').length;
                const answered = Object.keys(this.answers).length;
                const percentage = Math.round((answered / total) * 100);
                
                $('#progressBar').css('width', percentage + '%');
                $('#progressText').text(percentage + '%');
            },

            preventAccidentalLeave: function() {
                $(window).on('beforeunload', function(e) {
                    if ($('.exam-test-wrapper').length) {
                        e.preventDefault();
                        return 'Bạn có chắc muốn rời khỏi trang? Tiến trình của bạn sẽ được lưu.';
                    }
                });
            }
        };

        // Initialize exam app
        // Note: Main exam logic is in template file
    }

    // ==================== GENERAL ENHANCEMENTS ====================

    // Smooth scroll for anchor links
    $('a[href^="#"]').on('click', function(e) {
        const target = $(this.getAttribute('href'));
        if (target.length) {
            e.preventDefault();
            $('html, body').animate({
                scrollTop: target.offset().top - 100
            }, 500);
        }
    });

    // Add loading state to buttons
    $('form').on('submit', function() {
        $(this).find('button[type="submit"]').prop('disabled', true).addClass('loading');
    });

    // Lazy load images
    if ('IntersectionObserver' in window) {
        const imageObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src;
                    img.classList.add('loaded');
                    imageObserver.unobserve(img);
                }
            });
        });

        document.querySelectorAll('img[data-src]').forEach(img => {
            imageObserver.observe(img);
        });
    }

    // Print functionality
    $('.print-exam').on('click', function(e) {
        e.preventDefault();
        window.print();
    });

    // Share exam
    if (navigator.share && $('.share-exam').length) {
        $('.share-exam').on('click', async function(e) {
            e.preventDefault();
            const title = $(this).data('title') || document.title;
            const url = window.location.href;
            
            try {
                await navigator.share({ title, url });
                showNotification('Đã chia sẻ thành công!', 'success');
            } catch (err) {
                if (err.name !== 'AbortError') {
                    console.error('Share failed:', err);
                }
            }
        });
    }

    // Keyboard shortcuts
    $(document).on('keydown', function(e) {
        // Ctrl/Cmd + S to save
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            if ($('.exam-test-wrapper').length) {
                $('[data-action="save"]').click();
            }
        }
    });

    // ==================== ACCESSIBILITY ====================

    // Skip to main content
    $('<a>')
        .attr({
            'href': '#main-content',
            'class': 'sr-only skip-link'
        })
        .text('Bỏ qua đến nội dung chính')
        .prependTo('body');

    // Focus management for modals
    $(document).on('show.modal', '.exam-modal', function() {
        $(this).find('button, a, input, select, textarea').first().focus();
    });

    // Announce dynamic content changes
    const announcer = $('<div>')
        .attr({
            'role': 'status',
            'aria-live': 'polite',
            'aria-atomic': 'true',
            'class': 'sr-only'
        })
        .appendTo('body');

    window.announce = function(message) {
        announcer.text(message);
    };

    // ==================== PERFORMANCE ====================

    // Debounce function
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Throttle function
    function throttle(func, limit) {
        let inThrottle;
        return function(...args) {
            if (!inThrottle) {
                func.apply(this, args);
                inThrottle = true;
                setTimeout(() => inThrottle = false, limit);
            }
        };
    }

    // Use debounce for search inputs
    $('.exam-filter-form input[type="search"]').on('input', debounce(function() {
        // Can add live search here if needed
    }, 500));

    // ==================== ERROR HANDLING ====================

    // Global AJAX error handler
    $(document).ajaxError(function(event, jqxhr, settings, thrownError) {
        console.error('AJAX Error:', thrownError);
        
        if (jqxhr.status === 403) {
            showNotification('Phiên làm việc đã hết hạn. Vui lòng tải lại trang.', 'error');
        } else if (jqxhr.status === 0) {
            showNotification('Không có kết nối mạng. Vui lòng kiểm tra lại.', 'error');
        } else {
            showNotification('Có lỗi xảy ra. Vui lòng thử lại.', 'error');
        }
    });

    // Log errors to console in development
    window.onerror = function(msg, url, lineNo, columnNo, error) {
        console.error('Error:', {
            message: msg,
            url: url,
            line: lineNo,
            column: columnNo,
            error: error
        });
        return false;
    };

    // ==================== INITIALIZATION ====================

    console.log('Exam Online System Loaded - Version 1.0.0');

})(jQuery);

// ==================== SAVE PROGRESS ====================
$(document).on('click', '#btnSaveProgress', function() {

    const examId = $('#exam-test-app').data('exam-id');
    const answers = collectAnswers();

    $.post(exam_ajax.ajax_url, {
        action: 'save_exam_progress',
        nonce: exam_ajax.nonce,
        exam_id: examId,
        answers: answers
    }, function(res) {
        if (res.success) {
            showNotification("Đã lưu tạm bài làm!", "success");
        }
    });
});

// ==================== SUBMIT EXAM ====================
$(document).on('click', '#btnSubmitExam', function() {

    if (!confirm("Bạn chắc chắn muốn nộp bài?")) return;

    const examId = $('#exam-test-app').data('exam-id');
    const answers = collectAnswers();

    $.post(exam_ajax.ajax_url, {
        action: 'submit_exam',
        nonce: exam_ajax.nonce,
        exam_id: examId,
        answers: answers
    }, function(res) {
        if (res.success) {
            alert("Điểm của bạn: " + res.data.score);
            location.reload();
        }
    });
});

// Hàm thu thập bài làm
function collectAnswers() {
    const data = {};
    $('.question-card').each(function() {
        const qid = $(this).data('question-id');
        const inputs = $(this).find('input, textarea');

        inputs.each(function() {
            if ($(this).attr('type') === 'radio' && $(this).is(':checked')) {
                data[qid] = $(this).val();
            }
            if ($(this).attr('type') === 'checkbox') {
                if (!data[qid]) data[qid] = [];
                if ($(this).is(':checked')) data[qid].push($(this).val());
            }
            if ($(this).is('textarea')) {
                data[qid] = $(this).val();
            }
        });
    });
    return data;
}

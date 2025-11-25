<?php
/**
 * Template: Thi online
 * Shortcode: [exam_test]
 */

if (!defined('ABSPATH')) exit;

global $wpdb;

$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : '';

if (!$exam_id || $action !== 'start') {
    echo '<div class="exam-error">URL không hợp lệ. Vui lòng chọn đề thi từ danh sách.</div>';
    return;
}

// Lấy thông tin đề thi
$exam = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}exam_papers WHERE id = %d",
    $exam_id
));

if (!$exam) {
    echo '<div class="exam-error">Không tìm thấy đề thi.</div>';
    return;
}

// Kiểm tra giới hạn
$user_ip = $_SERVER['REMOTE_ADDR'];
$max_attempts = get_option('exam_max_attempts_per_day', 10);
$attempts_today = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}exam_results 
     WHERE exam_id = %d AND user_ip = %s 
     AND submit_time > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
    $exam_id, $user_ip
));

if ($attempts_today >= $max_attempts) {
    echo '<div class="exam-error">Bạn đã hết lượt thi cho đề này trong 24h. Vui lòng thử lại sau.</div>';
    return;
}

// Lấy câu hỏi
$question_ids = json_decode($exam->question_ids, true);
$questions = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}exam_questions WHERE id IN (" . implode(',', array_fill(0, count($question_ids), '%d')) . ") ORDER BY FIELD(id, " . implode(',', $question_ids) . ")",
    ...$question_ids
));

$total_points = 0;
foreach ($questions as $q) {
    $total_points += $q->points;
    if ($q->options) {
        $q->options_array = json_decode($q->options, true);
    }
}

$enable_file_upload = get_option('exam_enable_file_upload', 1);
?>

<div class="exam-test-wrapper" id="exam-test-app" data-exam-id="<?php echo $exam_id; ?>">
    <!-- Exam Header -->
    <div class="exam-test-header">
        <div class="header-left">
            <h1><?php echo esc_html($exam->title); ?></h1>
            <p><?php echo count($questions); ?> câu | <?php echo $total_points; ?> điểm</p>
        </div>
        <div class="header-right">
            <div class="timer-box" id="timer">
                <span class="timer-icon">⏱️</span>
                <span class="timer-text">--:--</span>
            </div>
        </div>
    </div>

    <!-- Progress Bar -->
    <div class="exam-progress-bar">
        <div class="progress-fill" id="progressBar" style="width: 0%"></div>
        <span class="progress-text" id="progressText">0%</span>
    </div>

    <!-- Questions Container -->
    <div class="exam-questions-container">
        <?php foreach ($questions as $index => $q): ?>
            <div class="question-card" data-question-id="<?php echo $q->id; ?>">
                <div class="question-header">
                    <span class="question-number">Câu <?php echo $index + 1; ?></span>
                    <span class="question-points"><?php echo $q->points; ?> điểm</span>
                    <span class="question-type-badge">
                        <?php
                        echo match($q->question_type) {
                            'true_false' => 'Đúng/Sai',
                            'single_choice' => 'Trắc nghiệm',
                            'multiple_choice' => 'Chọn nhiều',
                            'essay' => 'Tự luận'
                        };
                        ?>
                    </span>
                </div>

                <div class="question-content">
                    <?php echo wp_kses_post($q->question_text); ?>
                </div>

                <div class="question-answers">
                    <?php if ($q->question_type === 'true_false'): ?>
                        <!-- Đúng/Sai -->
                        <label class="answer-option">
                            <input type="radio" name="question_<?php echo $q->id; ?>" value="true">
                            <span class="option-label">Đúng</span>
                        </label>
                        <label class="answer-option">
                            <input type="radio" name="question_<?php echo $q->id; ?>" value="false">
                            <span class="option-label">Sai</span>
                        </label>

                    <?php elseif ($q->question_type === 'single_choice'): ?>
                        <!-- Trắc nghiệm 1 đáp án -->
                        <?php foreach ($q->options_array as $opt_index => $option): ?>
                            <label class="answer-option">
                                <input type="radio" name="question_<?php echo $q->id; ?>" value="<?php echo $opt_index; ?>">
                                <span class="option-label">
                                    <strong><?php echo chr(65 + $opt_index); ?>.</strong> <?php echo esc_html($option); ?>
                                </span>
                            </label>
                        <?php endforeach; ?>

                    <?php elseif ($q->question_type === 'multiple_choice'): ?>
                        <!-- Trắc nghiệm nhiều đáp án -->
                        <p class="multiple-hint">⚠️ Câu hỏi này có thể có nhiều đáp án đúng</p>
                        <?php foreach ($q->options_array as $opt_index => $option): ?>
                            <label class="answer-option">
                                <input type="checkbox" name="question_<?php echo $q->id; ?>[]" value="<?php echo $opt_index; ?>">
                                <span class="option-label">
                                    <strong><?php echo chr(65 + $opt_index); ?>.</strong> <?php echo esc_html($option); ?>
                                </span>
                            </label>
                        <?php endforeach; ?>

                    <?php elseif ($q->question_type === 'essay'): ?>
                        <!-- Tự luận -->
                        <textarea class="essay-textarea" 
                                  name="question_<?php echo $q->id; ?>" 
                                  rows="8" 
                                  placeholder="Nhập câu trả lời của bạn..."></textarea>
                        
                        <?php if ($enable_file_upload): ?>
                            <div class="file-upload-section">
                                <label class="file-upload-btn">
                                    📎 Đính kèm file (tùy chọn)
                                    <input type="file" class="file-input" 
                                           accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" 
                                           data-question-id="<?php echo $q->id; ?>">
                                </label>
                                <div class="uploaded-files" id="files_<?php echo $q->id; ?>"></div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Submit Section -->
    <div class="exam-submit-section">
        <button type="button" class="btn btn-secondary" onclick="saveProgress()" id="btnSaveProgress">
            💾 Lưu tạm
        </button>
        <button type="button" class="btn btn-primary" onclick="submitExam()" id="btnSubmitExam">
            ✅ Nộp bài
        </button>
    </div>
</div>

<!-- Result Modal -->
<div id="resultModal" class="exam-modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h2>🎉 Kết quả bài thi</h2>
        </div>
        <div class="modal-body" id="modalBody">
            <!-- Results will be inserted here -->
        </div>
        <div class="modal-footer">
            <a href="<?php echo remove_query_arg(['exam_id', 'action']); ?>" class="btn btn-primary">
                Quay lại danh sách
            </a>
            <button type="button" class="btn btn-secondary" onclick="closeModal()">
                Xem lại bài thi
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    const examId = <?php echo $exam_id; ?>;
    const duration = <?php echo $exam->duration; ?>;
    const totalQuestions = <?php echo count($questions); ?>;
    const startTime = new Date().toISOString();
    let timeRemaining = duration * 60;
    let timerInterval;
    let uploadedFiles = {};

    // Load saved progress
    loadSavedProgress();

    // Start timer
    startTimer();

    // Auto-save every 30 seconds
    setInterval(saveProgress, 30000);

    // Track answer changes
    document.querySelectorAll('input[type="radio"], input[type="checkbox"], textarea').forEach(el => {
        el.addEventListener('change', updateProgress);
    });

    // File upload handlers
    document.querySelectorAll('.file-input').forEach(input => {
        input.addEventListener('change', handleFileUpload);
    });

    function startTimer() {
        updateTimerDisplay();
        timerInterval = setInterval(() => {
            timeRemaining--;
            updateTimerDisplay();
            
            if (timeRemaining <= 0) {
                clearInterval(timerInterval);
                alert('Hết giờ! Bài thi sẽ được nộp tự động.');
                submitExam();
            } else if (timeRemaining === 300) {
                alert('Còn 5 phút nữa hết giờ!');
            }
        }, 1000);
    }

    function updateTimerDisplay() {
        const minutes = Math.floor(timeRemaining / 60);
        const seconds = timeRemaining % 60;
        const timerEl = document.querySelector('.timer-text');
        timerEl.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        
        if (timeRemaining <= 300) {
            timerEl.style.color = '#dc3545';
        }
    }

    function updateProgress() {
        let answered = 0;
        document.querySelectorAll('.question-card').forEach(card => {
            const qId = card.dataset.questionId;
            const radios = card.querySelectorAll('input[type="radio"]');
            const checkboxes = card.querySelectorAll('input[type="checkbox"]');
            const textarea = card.querySelector('textarea');
            
            if (radios.length > 0) {
                if (Array.from(radios).some(r => r.checked)) answered++;
            } else if (checkboxes.length > 0) {
                if (Array.from(checkboxes).some(c => c.checked)) answered++;
            } else if (textarea) {
                if (textarea.value.trim() !== '') answered++;
            }
        });
        
        const percentage = Math.round((answered / totalQuestions) * 100);
        document.getElementById('progressBar').style.width = percentage + '%';
        document.getElementById('progressText').textContent = percentage + '%';
    }

    function collectAnswers() {
        const answers = {};
        
        document.querySelectorAll('.question-card').forEach(card => {
            const qId = card.dataset.questionId;
            const radios = card.querySelectorAll('input[type="radio"]:checked');
            const checkboxes = card.querySelectorAll('input[type="checkbox"]:checked');
            const textarea = card.querySelector('textarea');
            
            if (radios.length > 0) {
                answers[qId] = radios[0].value;
            } else if (checkboxes.length > 0) {
                answers[qId] = Array.from(checkboxes).map(c => c.value);
            } else if (textarea) {
                answers[qId] = textarea.value;
                if (uploadedFiles[qId]) {
                    answers[qId] += '\n\n[File đính kèm: ' + uploadedFiles[qId] + ']';
                }
            }
        });
        
        return answers;
    }

    window.saveProgress = function() {
        const answers = collectAnswers();
        localStorage.setItem('exam_' + examId + '_progress', JSON.stringify(answers));
        
        // Show notification
        const notification = document.createElement('div');
        notification.className = 'save-notification';
        notification.textContent = '✅ Đã lưu tạm';
        document.body.appendChild(notification);
        
        setTimeout(() => notification.remove(), 2000);
    }

    function loadSavedProgress() {
        const saved = localStorage.getItem('exam_' + examId + '_progress');
        if (!saved) return;
        
        try {
            const answers = JSON.parse(saved);
            
            Object.entries(answers).forEach(([qId, answer]) => {
                if (Array.isArray(answer)) {
                    // Multiple choice
                    answer.forEach(val => {
                        const checkbox = document.querySelector(`input[name="question_${qId}[]"][value="${val}"]`);
                        if (checkbox) checkbox.checked = true;
                    });
                } else if (typeof answer === 'string') {
                    // Text or single choice
                    const textarea = document.querySelector(`textarea[name="question_${qId}"]`);
                    const radio = document.querySelector(`input[name="question_${qId}"][value="${answer}"]`);
                    
                    if (textarea) {
                        textarea.value = answer;
                    } else if (radio) {
                        radio.checked = true;
                    }
                }
            });
            
            updateProgress();
        } catch (e) {
            console.error('Error loading saved progress:', e);
        }
    }

    window.submitExam = function() {
        if (!confirm('Bạn có chắc muốn nộp bài? Bạn sẽ không thể thay đổi câu trả lời sau khi nộp.')) {
            return;
        }
        
        clearInterval(timerInterval);
        
        const answers = collectAnswers();
        const unanswered = totalQuestions - Object.keys(answers).length;
        
        if (unanswered > 0) {
            if (!confirm(`Bạn còn ${unanswered} câu chưa trả lời. Bạn có chắc muốn nộp bài?`)) {
                timerInterval = setInterval(() => {
                    timeRemaining--;
                    updateTimerDisplay();
                    if (timeRemaining <= 0) {
                        clearInterval(timerInterval);
                        submitExam();
                    }
                }, 1000);
                return;
            }
        }
        
        // Show loading
        document.body.style.cursor = 'wait';
        
        jQuery.ajax({
            url: examData.ajaxurl,
            method: 'POST',
            data: {
                action: 'submit_exam',
                nonce: examData.nonce,
                exam_id: examId,
                answers: JSON.stringify(answers),
                start_time: startTime
            },
            success: function(response) {
                document.body.style.cursor = 'default';
                
                if (response.success) {
                    showResults(response.data);
                    localStorage.removeItem('exam_' + examId + '_progress');
                } else {
                    alert('Lỗi: ' + response.data.message);
                }
            },
            error: function() {
                document.body.style.cursor = 'default';
                alert('Có lỗi xảy ra khi nộp bài. Vui lòng thử lại.');
            }
        });
    }

    function showResults(data) {
        const percentage = data.percentage;
        const passed = percentage >= <?php echo $exam->passing_score; ?>;
        
        const html = `
            <div class="result-summary ${passed ? 'passed' : 'failed'}">
                <div class="result-icon">${passed ? '🎉' : '😔'}</div>
                <h3>${passed ? 'Chúc mừng! Bạn đã đạt' : 'Chưa đạt yêu cầu'}</h3>
                <div class="result-score-big">${percentage}%</div>
                <p>Điểm: <strong>${data.score}/${data.total_points}</strong></p>
                <p>Điểm đạt yêu cầu: <?php echo $exam->passing_score; ?>%</p>
            </div>
        `;
        
        document.getElementById('modalBody').innerHTML = html;
        document.getElementById('resultModal').style.display = 'flex';
    }

    window.closeModal = function() {
        document.getElementById('resultModal').style.display = 'none';
    }

    function handleFileUpload(event) {
        const file = event.target.files[0];
        const qId = event.target.dataset.questionId;
        
        if (!file) return;
        
        const formData = new FormData();
        formData.append('file', file);
        formData.append('action', 'upload_essay_file');
        formData.append('nonce', examData.nonce);
        
        jQuery.ajax({
            url: examData.ajaxurl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    uploadedFiles[qId] = response.data.url;
                    
                    const filesDiv = document.getElementById('files_' + qId);
                    filesDiv.innerHTML = `<div class="uploaded-file">✅ ${file.name}</div>`;
                } else {
                    alert('Lỗi upload: ' + response.data.message);
                }
            }
        });
    }

    // Prevent accidental page leave
    window.addEventListener('beforeunload', function(e) {
        if (timeRemaining > 0) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
})();
</script>

<style>
.exam-test-wrapper {
    max-width: 900px;
    margin: 0 auto;
    padding: 20px;
}

.exam-test-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.header-left h1 {
    margin: 0 0 5px 0;
    font-size: 24px;
    color: #333;
}

.header-left p {
    margin: 0;
    color: #666;
    font-size: 14px;
}

.timer-box {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 20px;
    background: #f0f6fc;
    border: 2px solid #2271b1;
    border-radius: 8px;
}

.timer-icon {
    font-size: 24px;
}

.timer-text {
    font-size: 24px;
    font-weight: bold;
    color: #2271b1;
    font-family: 'Courier New', monospace;
}

.exam-progress-bar {
    position: relative;
    height: 30px;
    background: #f0f0f0;
    border-radius: 15px;
    margin-bottom: 30px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #2271b1, #5ba0d0);
    transition: width 0.3s;
}

.progress-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-weight: bold;
    color: #333;
}

.exam-questions-container {
    display: flex;
    flex-direction: column;
    gap: 20px;
    margin-bottom: 30px;
}

.question-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    padding: 25px;
}

.question-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.question-number {
    font-size: 18px;
    font-weight: bold;
    color: #2271b1;
}

.question-points {
    background: #fff3cd;
    color: #856404;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.question-type-badge {
    background: #e7f5ff;
    color: #0c5686;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    margin-left: auto;
}

.question-content {
    font-size: 16px;
    line-height: 1.6;
    color: #333;
    margin-bottom: 20px;
}

.question-answers {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.answer-option {
    display: flex;
    align-items: center;
    padding: 15px;
    background: #f9f9f9;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s;
}

.answer-option:hover {
    background: #f0f6fc;
    border-color: #2271b1;
}

.answer-option input[type="radio"],
.answer-option input[type="checkbox"] {
    margin-right: 12px;
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.answer-option input:checked + .option-label {
    color: #2271b1;
    font-weight: 600;
}

.option-label {
    flex: 1;
    font-size: 15px;
    line-height: 1.5;
}

.multiple-hint {
    background: #fff3cd;
    color: #856404;
    padding: 10px 15px;
    border-radius: 6px;
    margin-bottom: 10px;
    font-size: 14px;
}

.essay-textarea {
    width: 100%;
    padding: 15px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 15px;
    line-height: 1.6;
    font-family: inherit;
    resize: vertical;
    transition: border-color 0.3s;
}

.essay-textarea:focus {
    outline: none;
    border-color: #2271b1;
}

.file-upload-section {
    margin-top: 15px;
}

.file-upload-btn {
    display: inline-block;
    padding: 10px 20px;
    background: #f0f6fc;
    color: #2271b1;
    border: 1px solid #2271b1;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: all 0.3s;
}

.file-upload-btn:hover {
    background: #2271b1;
    color: white;
}

.file-upload-btn input {
    display: none;
}

.uploaded-files {
    margin-top: 10px;
}

.uploaded-file {
    padding: 8px 12px;
    background: #d4edda;
    color: #155724;
    border-radius: 4px;
    font-size: 14px;
}

.exam-submit-section {
    display: flex;
    justify-content: center;
    gap: 20px;
    padding: 30px 20px;
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.btn {
    padding: 15px 40px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-block;
}

.btn-primary {
    background: #2271b1;
    color: white;
}

.btn-primary:hover {
    background: #135e96;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #545b62;
}

.exam-modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.7);
    z-index: 10000;
    align-items: center;
    justify-content: center;
}

.modal-content {
    background: white;
    border-radius: 12px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 10px 40px rgba(0,0,0,0.3);
}

.modal-header {
    padding: 25px;
    border-bottom: 2px solid #f0f0f0;
}

.modal-header h2 {
    margin: 0;
    color: #333;
}

.modal-body {
    padding: 30px 25px;
}

.modal-footer {
    padding: 20px 25px;
    border-top: 2px solid #f0f0f0;
    display: flex;
    gap: 15px;
    justify-content: center;
}

.result-summary {
    text-align: center;
}

.result-icon {
    font-size: 80px;
    margin-bottom: 20px;
}

.result-summary h3 {
    font-size: 28px;
    margin-bottom: 20px;
}

.result-score-big {
    font-size: 64px;
    font-weight: bold;
    color: #2271b1;
    margin-bottom: 15px;
}

.result-summary.passed .result-score-big {
    color: #28a745;
}

.result-summary.failed .result-score-big {
    color: #dc3545;
}

.save-notification {
    position: fixed;
    top: 20px;
    right: 20px;
    background: #28a745;
    color: white;
    padding: 15px 25px;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    z-index: 9999;
    animation: slideIn 0.3s, slideOut 0.3s 1.7s;
}

@keyframes slideIn {
    from { transform: translateX(400px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

@keyframes slideOut {
    from { transform: translateX(0); opacity: 1; }
    to { transform: translateX(400px); opacity: 0; }
}

@media (max-width: 768px) {
    .exam-test-header {
        flex-direction: column;
        gap: 15px;
    }
    
    .header-left {
        text-align: center;
    }
    
    .exam-submit-section {
        flex-direction: column;
    }
    
    .modal-footer {
        flex-direction: column;
    }
}
</style>
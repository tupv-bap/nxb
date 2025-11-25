<?php
/**
 * Template: Chi tiết đề thi
 * Shortcode: [exam_detail]
 */

if (!defined('ABSPATH')) exit;

global $wpdb;

$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if (!$exam_id) {
    echo '<div class="exam-error">Vui lòng chọn một đề thi để xem chi tiết.</div>';
    return;
}

// Lấy thông tin đề thi
$exam = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}exam_papers WHERE id = %d",
    $exam_id
));

if (!$exam) {
    echo '<div class="exam-error">Không tìm thấy đề thi này.</div>';
    return;
}

// Lấy câu hỏi
$question_ids = json_decode($exam->question_ids, true);
$questions = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}exam_questions WHERE id IN (" . implode(',', array_fill(0, count($question_ids), '%d')) . ") ORDER BY FIELD(id, " . implode(',', $question_ids) . ")",
    ...$question_ids
));

// Tính tổng điểm
$total_points = 0;
$question_types = [];
foreach ($questions as $q) {
    $total_points += $q->points;
    if (!isset($question_types[$q->question_type])) {
        $question_types[$q->question_type] = 0;
    }
    $question_types[$q->question_type]++;
}

// Lấy kết quả thi trước đó của user
$user_ip = $_SERVER['REMOTE_ADDR'];
$previous_results = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}exam_results 
     WHERE exam_id = %d AND user_ip = %s 
     ORDER BY submit_time DESC 
     LIMIT 5",
    $exam_id, $user_ip
));

// Kiểm tra số lần thi còn lại
$max_attempts = get_option('exam_max_attempts_per_day', 10);
$attempts_today = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}exam_results 
     WHERE exam_id = %d AND user_ip = %s 
     AND submit_time > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
    $exam_id, $user_ip
));
$remaining_attempts = max(0, $max_attempts - $attempts_today);

// Thống kê đề thi
$total_attempts = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}exam_results WHERE exam_id = %d",
    $exam_id
));
$avg_score = $wpdb->get_var($wpdb->prepare(
    "SELECT AVG(score / total_points * 100) FROM {$wpdb->prefix}exam_results WHERE exam_id = %d",
    $exam_id
));
?>

<div class="exam-detail-wrapper">
    <!-- Breadcrumb -->
    <div class="exam-breadcrumb">
        <?php $list_page = $this->get_shortcode_page_permalink('exam_list'); ?>
        <a href="<?php echo esc_url( add_query_arg('exam_id', $exam->id, $list_page) ); ?>">← Quay lại danh sách</a>
    </div>

    <!-- Exam Header -->
    <div class="exam-detail-header">
        <div class="exam-header-content">
            <h1><?php echo esc_html($exam->title); ?></h1>
            <div class="exam-badges-row">
                <span class="badge badge-subject"><?php echo esc_html($exam->subject); ?></span>
                <span class="badge badge-category"><?php echo esc_html($exam->category); ?></span>
            </div>
            <?php if ($exam->description): ?>
                <p class="exam-header-description"><?php echo esc_html($exam->description); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="exam-detail-grid">
        <!-- Left Column: Exam Info -->
        <div class="exam-info-column">
            <!-- Exam Stats -->
            <div class="info-card">
                <h2>📊 Thông tin đề thi</h2>
                <div class="info-stats">
                    <div class="stat-row">
                        <span class="stat-label">Số câu hỏi:</span>
                        <span class="stat-value"><?php echo count($questions); ?> câu</span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Tổng điểm:</span>
                        <span class="stat-value"><?php echo $total_points; ?> điểm</span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Thời gian:</span>
                        <span class="stat-value"><?php echo $exam->duration; ?> phút</span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Điểm đạt:</span>
                        <span class="stat-value"><?php echo $exam->passing_score; ?>%</span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Tổng lượt thi:</span>
                        <span class="stat-value"><?php echo number_format($total_attempts); ?></span>
                    </div>
                    <?php if ($avg_score): ?>
                        <div class="stat-row">
                            <span class="stat-label">Điểm trung bình:</span>
                            <span class="stat-value"><?php echo round($avg_score, 1); ?>%</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Question Types -->
            <div class="info-card">
                <h2>📝 Cấu trúc đề thi</h2>
                <div class="question-types">
                    <?php
                    $type_labels = [
                        'true_false' => 'Đúng/Sai',
                        'single_choice' => 'Trắc nghiệm (1 đáp án)',
                        'multiple_choice' => 'Trắc nghiệm (nhiều đáp án)',
                        'essay' => 'Tự luận'
                    ];
                    foreach ($question_types as $type => $count):
                    ?>
                        <div class="type-row">
                            <span><?php echo $type_labels[$type]; ?>:</span>
                            <strong><?php echo $count; ?> câu</strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Attempt Status -->
            <div class="info-card attempt-status">
                <h2>⚡ Trạng thái làm bài</h2>
                <?php if ($remaining_attempts > 0): ?>
                    <div class="status-allowed">
                        <div class="status-icon">✅</div>
                        <div class="status-text">
                            <p><strong>Bạn có thể làm bài!</strong></p>
                            <p>Còn lại: <strong><?php echo $remaining_attempts; ?></strong> lượt trong 24h</p>
                        </div>
                    </div>
                    
                    <?php $test_page = $this->get_shortcode_page_permalink('exam_test'); ?>
                    <a href="<?php echo esc_url( add_query_arg(array('exam_id' => $exam_id, 'action' => 'start'), $test_page) ); ?>" 
                    class="btn btn-start-exam">🚀 Bắt đầu làm bài</a>

                <?php else: ?>
                    <div class="status-blocked">
                        <div class="status-icon">⛔</div>
                        <div class="status-text">
                            <p><strong>Đã hết lượt thi!</strong></p>
                            <p>Bạn đã sử dụng hết <?php echo $max_attempts; ?> lượt trong 24h. Vui lòng thử lại sau.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Column: Previous Results -->
        <div class="exam-results-column">
            <?php if (!empty($previous_results)): ?>
                <div class="info-card">
                    <h2>📈 Kết quả thi trước đó</h2>
                    <p class="results-intro">Bạn đã làm đề này <?php echo count($previous_results); ?> lần</p>

                    <div class="results-list">
                        <?php foreach ($previous_results as $index => $result): ?>
                            <?php
                            $percentage = round(($result->score / $result->total_points) * 100, 1);
                            $passed = $percentage >= $exam->passing_score;
                            $answers_data = json_decode($result->answers, true);
                            ?>
                            <div class="result-item <?php echo $passed ? 'passed' : 'failed'; ?>">
                                <div class="result-header">
                                    <div class="result-number">Lần <?php echo $index + 1; ?></div>
                                    <div class="result-badge <?php echo $passed ? 'badge-passed' : 'badge-failed'; ?>">
                                        <?php echo $passed ? '✅ Đạt' : '❌ Chưa đạt'; ?>
                                    </div>
                                </div>

                                <div class="result-score">
                                    <div class="score-circle">
                                        <svg viewBox="0 0 36 36">
                                            <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                                            <path class="circle-progress" stroke-dasharray="<?php echo $percentage; ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                                        </svg>
                                        <div class="score-text"><?php echo $percentage; ?>%</div>
                                    </div>
                                    <div class="score-details">
                                        <p>Điểm: <strong><?php echo $result->score; ?>/<?php echo $result->total_points; ?></strong></p>
                                        <p class="result-time"><?php echo date('d/m/Y H:i', strtotime($result->submit_time)); ?></p>
                                    </div>
                                </div>

                                <!-- Toggle button -->
                                <button class="btn-show-answers" onclick="toggleAnswers(<?php echo $result->id; ?>)">
                                    📋 Xem chi tiết đáp án
                                </button>

                                <!-- Detailed answers (hidden by default) -->
                                <div id="answers-<?php echo $result->id; ?>" class="detailed-answers" style="display: none;">
                                    <?php foreach ($questions as $q_index => $q): ?>
                                        <?php
                                        $user_answer_data = $answers_data[$q->id] ?? null;
                                        $is_correct = $user_answer_data['is_correct'] ?? false;
                                        ?>
                                        <div class="answer-detail <?php echo $is_correct ? 'correct' : 'incorrect'; ?>">
                                            <div class="question-number">
                                                <?php echo $is_correct ? '✅' : '❌'; ?> Câu <?php echo $q_index + 1; ?>
                                            </div>
                                            <div class="question-text">
                                                <?php echo wp_trim_words(strip_tags($q->question_text), 15); ?>
                                            </div>

                                            <?php if ($q->question_type === 'essay'): ?>
                                                <div class="essay-answer">
                                                    <p><strong>Câu tự luận</strong> - Luôn được tính điểm tối đa</p>
                                                    <?php if ($q->essay_guide): ?>
                                                        <div class="essay-guide">
                                                            <strong>Hướng dẫn đáp án:</strong>
                                                            <?php echo wp_kses_post($q->essay_guide); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="answer-info">
                                                    <p><strong>Điểm:</strong> <?php echo $user_answer_data['points'] ?? 0; ?>/<?php echo $q->points; ?></p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="info-card no-results">
                    <div class="no-results-icon">📝</div>
                    <h3>Chưa có kết quả</h3>
                    <p>Bạn chưa làm đề thi này lần nào. Hãy bắt đầu ngay!</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleAnswers(resultId) {
    const answersDiv = document.getElementById('answers-' + resultId);
    const button = event.target;
    
    if (answersDiv.style.display === 'none') {
        answersDiv.style.display = 'block';
        button.textContent = '📋 Ẩn chi tiết đáp án';
    } else {
        answersDiv.style.display = 'none';
        button.textContent = '📋 Xem chi tiết đáp án';
    }
}
</script>

<style>
.exam-detail-wrapper {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.exam-breadcrumb {
    margin-bottom: 20px;
}

.exam-breadcrumb a {
    color: #2271b1;
    text-decoration: none;
    font-size: 14px;
}

.exam-breadcrumb a:hover {
    text-decoration: underline;
}

.exam-detail-header {
    background: linear-gradient(135deg, #2271b1 0%, #135e96 100%);
    color: white;
    padding: 40px 30px;
    border-radius: 12px;
    margin-bottom: 30px;
    box-shadow: 0 4px 16px rgba(34, 113, 177, 0.3);
}

.exam-detail-header h1 {
    font-size: 32px;
    margin: 0 0 15px 0;
    color: white;
}

.exam-badges-row {
    display: flex;
    gap: 10px;
    margin-bottom: 15px;
}

.exam-badges-row .badge {
    background: rgba(255, 255, 255, 0.2);
    color: white;
    padding: 6px 14px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 600;
}

.exam-header-description {
    color: rgba(255, 255, 255, 0.9);
    line-height: 1.6;
    margin: 0;
}

.exam-detail-grid {
    display: grid;
    grid-template-columns: 400px 1fr;
    gap: 30px;
}

.info-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    padding: 25px;
    margin-bottom: 20px;
}

.info-card h2 {
    font-size: 18px;
    color: #333;
    margin: 0 0 20px 0;
    padding-bottom: 12px;
    border-bottom: 2px solid #f0f0f0;
}

.info-stats,
.question-types {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.stat-row,
.type-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #f5f5f5;
}

.stat-row:last-child,
.type-row:last-child {
    border-bottom: none;
}

.stat-label {
    color: #666;
}

.stat-value {
    font-weight: 600;
    color: #2271b1;
}

.attempt-status {
    border: 2px solid #f0f0f0;
}

.status-allowed,
.status-blocked {
    display: flex;
    gap: 15px;
    align-items: center;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 15px;
}

.status-allowed {
    background: #d4edda;
}

.status-blocked {
    background: #f8d7da;
}

.status-icon {
    font-size: 48px;
}

.status-text p {
    margin: 5px 0;
    color: #333;
}

.btn-start-exam {
    display: block;
    width: 100%;
    padding: 15px;
    background: #2271b1;
    color: white;
    text-align: center;
    text-decoration: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    transition: background 0.3s;
}

.btn-start-exam:hover {
    background: #135e96;
}

.results-intro {
    color: #666;
    margin-bottom: 20px;
    font-size: 14px;
}

.results-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.result-item {
    border: 2px solid #f0f0f0;
    border-radius: 8px;
    padding: 20px;
    transition: all 0.3s;
}

.result-item.passed {
    border-color: #d4edda;
    background: #f8fff9;
}

.result-item.failed {
    border-color: #f8d7da;
    background: #fffafa;
}

.result-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.result-number {
    font-weight: 600;
    color: #333;
}

.badge-passed {
    background: #28a745;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.badge-failed {
    background: #dc3545;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.result-score {
    display: flex;
    gap: 20px;
    align-items: center;
    margin-bottom: 15px;
}

.score-circle {
    position: relative;
    width: 80px;
    height: 80px;
}

.score-circle svg {
    width: 100%;
    height: 100%;
    transform: rotate(-90deg);
}

.circle-bg {
    fill: none;
    stroke: #f0f0f0;
    stroke-width: 3;
}

.circle-progress {
    fill: none;
    stroke: #2271b1;
    stroke-width: 3;
    stroke-linecap: round;
    transition: stroke-dasharray 0.5s;
}

.result-item.passed .circle-progress {
    stroke: #28a745;
}

.result-item.failed .circle-progress {
    stroke: #dc3545;
}

.score-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 18px;
    font-weight: bold;
    color: #2271b1;
}

.score-details p {
    margin: 5px 0;
    color: #333;
}

.result-time {
    font-size: 13px;
    color: #666;
}

.btn-show-answers {
    width: 100%;
    padding: 10px;
    background: #f0f6fc;
    color: #2271b1;
    border: 1px solid #2271b1;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: all 0.3s;
}

.btn-show-answers:hover {
    background: #2271b1;
    color: white;
}

.detailed-answers {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #e0e0e0;
}

.answer-detail {
    padding: 15px;
    margin-bottom: 10px;
    border-radius: 6px;
    border-left: 4px solid #e0e0e0;
}

.answer-detail.correct {
    background: #f0f9f0;
    border-left-color: #28a745;
}

.answer-detail.incorrect {
    background: #fff5f5;
    border-left-color: #dc3545;
}

.question-number {
    font-weight: 600;
    margin-bottom: 8px;
    color: #333;
}

.question-text {
    color: #666;
    margin-bottom: 10px;
    font-size: 14px;
}

.essay-guide {
    background: #f9f9f9;
    padding: 12px;
    border-radius: 4px;
    margin-top: 10px;
    font-size: 14px;
    line-height: 1.6;
}

.answer-info {
    font-size: 14px;
    color: #666;
}

.answer-info p {
    margin: 5px 0;
}

.no-results {
    text-align: center;
    padding: 60px 20px;
}

.no-results-icon {
    font-size: 64px;
    margin-bottom: 20px;
}

.no-results h3 {
    font-size: 22px;
    color: #333;
    margin: 0 0 10px 0;
}

.no-results p {
    color: #666;
    margin: 0;
}

@media (max-width: 968px) {
    .exam-detail-grid {
        grid-template-columns: 1fr;
    }
}
</style>
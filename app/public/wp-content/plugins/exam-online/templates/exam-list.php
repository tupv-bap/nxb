<?php
/**
 * Template: Danh sách đề thi
 * Shortcode: [exam_list]
 */

if (!defined('ABSPATH')) exit;

global $wpdb;

// Lấy danh sách môn học
$subjects = $wpdb->get_results("
    SELECT subject, COUNT(*) as exam_count
    FROM {$wpdb->prefix}exam_papers
    GROUP BY subject
    ORDER BY subject
");

// Lấy danh sách tỉnh/category
$categories = $wpdb->get_results("
    SELECT category, COUNT(*) as exam_count
    FROM {$wpdb->prefix}exam_papers
    GROUP BY category
    ORDER BY category
");

// Xử lý filter
$selected_subject = isset($_GET['subject']) ? sanitize_text_field($_GET['subject']) : '';
$selected_category = isset($_GET['category']) ? sanitize_text_field($_GET['category']) : '';
$search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';

$where = "1=1";
if ($selected_subject) {
    $where .= $wpdb->prepare(" AND subject = %s", $selected_subject);
}
if ($selected_category) {
    $where .= $wpdb->prepare(" AND category = %s", $selected_category);
}
if ($search) {
    $where .= $wpdb->prepare(" AND (title LIKE %s OR description LIKE %s)", 
        '%' . $wpdb->esc_like($search) . '%',
        '%' . $wpdb->esc_like($search) . '%'
    );
}

// Lấy danh sách đề thi
$exams = $wpdb->get_results("
    SELECT * FROM {$wpdb->prefix}exam_papers
    WHERE $where
    ORDER BY created_at DESC
");

// Lấy số lượt thi cho mỗi đề
foreach ($exams as $exam) {
    $exam->attempt_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}exam_results WHERE exam_id = %d",
        $exam->id
    ));
    $exam->question_count = count(json_decode($exam->question_ids, true));
}
?>

<div class="exam-list-wrapper">
    <!-- Header -->
    <div class="exam-list-header">
        <h1>📚 Danh sách Đề thi</h1>
        <p class="exam-list-description">Chọn môn học và đề thi để bắt đầu làm bài</p>
    </div>

    <!-- Filters -->
    <div class="exam-filters-section">
        <form method="get" class="exam-filter-form">
            <div class="filter-group">
                <label>🔍 Tìm kiếm:</label>
                <input type="search" name="search" value="<?php echo esc_attr($search); ?>" 
                       placeholder="Tìm kiếm đề thi..." class="filter-input">
            </div>

            <div class="filter-group">
                <label>📖 Môn học:</label>
                <select name="subject" class="filter-select">
                    <option value="">-- Tất cả môn --</option>
                    <?php foreach ($subjects as $subj): ?>
                        <option value="<?php echo esc_attr($subj->subject); ?>" 
                                <?php selected($selected_subject, $subj->subject); ?>>
                            <?php echo esc_html($subj->subject); ?> (<?php echo $subj->exam_count; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label>🗺️ Tỉnh/Thành:</label>
                <select name="category" class="filter-select">
                    <option value="">-- Tất cả tỉnh --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo esc_attr($cat->category); ?>" 
                                <?php selected($selected_category, $cat->category); ?>>
                            <?php echo esc_html($cat->category); ?> (<?php echo $cat->exam_count; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Lọc</button>
                <a href="<?php echo get_permalink(); ?>" class="btn btn-secondary">Xóa lọc</a>
            </div>
        </form>
    </div>

    <!-- Subjects Grid -->
    <?php if (empty($selected_subject) && empty($search)): ?>
        <div class="subjects-grid">
            <h2>Chọn môn học</h2>
            <div class="subjects-list">
                <?php foreach ($subjects as $subj): ?>
                    <a href="<?php echo add_query_arg('subject', urlencode($subj->subject)); ?>" 
                       class="subject-card">
                        <div class="subject-icon">📖</div>
                        <h3><?php echo esc_html($subj->subject); ?></h3>
                        <p><?php echo $subj->exam_count; ?> đề thi</p>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Exams List -->
    <div class="exams-grid">
        <?php if (!empty($exams)): ?>
            <h2>
                <?php if ($selected_subject): ?>
                    Đề thi môn <?php echo esc_html($selected_subject); ?>
                <?php elseif ($search): ?>
                    Kết quả tìm kiếm: "<?php echo esc_html($search); ?>"
                <?php else: ?>
                    Tất cả đề thi
                <?php endif; ?>
                <span class="exam-count">(<?php echo count($exams); ?> đề)</span>
            </h2>

            <div class="exams-list">
                <?php foreach ($exams as $exam): ?>
                    <div class="exam-card">
                        <div class="exam-card-header">
                            <h3 class="exam-title"><?php echo esc_html($exam->title); ?></h3>
                            <div class="exam-badges">
                                <span class="badge badge-subject"><?php echo esc_html($exam->subject); ?></span>
                                <span class="badge badge-category"><?php echo esc_html($exam->category); ?></span>
                            </div>
                        </div>

                        <?php if ($exam->description): ?>
                            <p class="exam-description"><?php echo esc_html(wp_trim_words($exam->description, 20)); ?></p>
                        <?php endif; ?>

                        <div class="exam-meta">
                            <div class="meta-item">
                                <span class="meta-icon">❓</span>
                                <span><?php echo $exam->question_count; ?> câu hỏi</span>
                            </div>
                            <div class="meta-item">
                                <span class="meta-icon">⏱️</span>
                                <span><?php echo $exam->duration; ?> phút</span>
                            </div>
                            <div class="meta-item">
                                <span class="meta-icon">🎯</span>
                                <span>Điểm đạt: <?php echo $exam->passing_score; ?>%</span>
                            </div>
                            <div class="meta-item">
                                <span class="meta-icon">👥</span>
                                <span><?php echo number_format($exam->attempt_count); ?> lượt thi</span>
                            </div>
                        </div>
                        <?php
                        // Permalink trang chứa shortcode [exam_detail] và [exam_test]
                        $detail_page = $this->get_shortcode_page_permalink('exam_detail');
                        $test_page   = $this->get_shortcode_page_permalink('exam_test');
                        ?>
                        <div class="exam-card-footer">
                            <a href="<?php echo esc_url( add_query_arg('exam_id', $exam->id, $detail_page) ); ?>" 
                            class="btn btn-detail">
                                Xem chi tiết
                            </a>
                            <a href="<?php echo esc_url( add_query_arg(array('exam_id' => $exam->id, 'action' => 'start'), $test_page) ); ?>" 
                            class="btn btn-primary">
                                Bắt đầu thi
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <div class="no-exams-found">
                <div class="no-exams-icon">📭</div>
                <h3>Không tìm thấy đề thi nào</h3>
                <p>Vui lòng thử lại với bộ lọc khác hoặc liên hệ quản trị viên.</p>
                <a href="<?php echo get_permalink(); ?>" class="btn btn-primary">Xem tất cả đề thi</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.exam-list-wrapper {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.exam-list-header {
    text-align: center;
    margin-bottom: 40px;
}

.exam-list-header h1 {
    font-size: 32px;
    color: #2271b1;
    margin-bottom: 10px;
}

.exam-list-description {
    color: #666;
    font-size: 16px;
}

.exam-filters-section {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 30px;
}

.exam-filter-form {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto;
    gap: 15px;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.filter-group label {
    font-weight: 600;
    color: #333;
    font-size: 14px;
}

.filter-input,
.filter-select {
    padding: 10px 15px;
    border: 1px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    transition: border-color 0.3s;
}

.filter-input:focus,
.filter-select:focus {
    outline: none;
    border-color: #2271b1;
}

.filter-actions {
    display: flex;
    gap: 10px;
}

.subjects-grid {
    margin-bottom: 40px;
}

.subjects-grid h2 {
    font-size: 24px;
    color: #333;
    margin-bottom: 20px;
}

.subjects-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 20px;
}

.subject-card {
    background: white;
    padding: 30px;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    text-align: center;
    text-decoration: none;
    transition: transform 0.3s, box-shadow 0.3s;
}

.subject-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
}

.subject-icon {
    font-size: 48px;
    margin-bottom: 15px;
}

.subject-card h3 {
    color: #2271b1;
    font-size: 18px;
    margin-bottom: 8px;
}

.subject-card p {
    color: #666;
    margin: 0;
}

.exams-grid h2 {
    font-size: 24px;
    color: #333;
    margin-bottom: 20px;
}

.exam-count {
    color: #666;
    font-size: 18px;
    font-weight: normal;
}

.exams-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
}

.exam-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 15px;
    transition: transform 0.3s, box-shadow 0.3s;
}

.exam-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
}

.exam-card-header {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.exam-title {
    font-size: 18px;
    color: #333;
    margin: 0;
    line-height: 1.4;
}

.exam-badges {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.badge-subject {
    background: #e7f5ff;
    color: #0c5686;
}

.badge-category {
    background: #fff3cd;
    color: #856404;
}

.exam-description {
    color: #666;
    font-size: 14px;
    line-height: 1.5;
    margin: 0;
}

.exam-meta {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #666;
    font-size: 14px;
}

.meta-icon {
    font-size: 16px;
}

.exam-card-footer {
    display: flex;
    gap: 10px;
    padding-top: 10px;
    border-top: 1px solid #eee;
}

.btn {
    padding: 10px 20px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    cursor: pointer;
    border: none;
    transition: all 0.3s;
    flex: 1;
}

.btn-primary {
    background: #2271b1;
    color: white;
}

.btn-primary:hover {
    background: #135e96;
}

.btn-secondary {
    background: #f0f0f0;
    color: #333;
}

.btn-secondary:hover {
    background: #ddd;
}

.btn-detail {
    background: white;
    color: #2271b1;
    border: 1px solid #2271b1;
}

.btn-detail:hover {
    background: #f0f6fc;
}

.no-exams-found {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.no-exams-icon {
    font-size: 64px;
    margin-bottom: 20px;
}

.no-exams-found h3 {
    font-size: 24px;
    color: #333;
    margin-bottom: 10px;
}

.no-exams-found p {
    color: #666;
    margin-bottom: 20px;
}

@media (max-width: 768px) {
    .exam-filter-form {
        grid-template-columns: 1fr;
    }
    
    .exams-list {
        grid-template-columns: 1fr;
    }
    
    .subjects-list {
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    }
    
    .exam-meta {
        grid-template-columns: 1fr;
    }
}
</style>
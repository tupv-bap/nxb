<?php
/**
 * AJAX Handlers cho plugin Thi Online
 * Include file này vào plugin chính
 */

if (!defined('ABSPATH')) exit;

// Load questions with filters (NEW)
add_action('wp_ajax_load_questions_filtered', 'exam_load_questions_filtered');
function exam_load_questions_filtered() {
    global $wpdb;
    
    $subject = isset($_POST['subject']) ? sanitize_text_field($_POST['subject']) : '';
    $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : '';
    $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
    
    $where = "1=1";
    
    if ($subject) {
        $where .= $wpdb->prepare(" AND subject = %s", $subject);
    }
    
    if ($type) {
        $where .= $wpdb->prepare(" AND question_type = %s", $type);
    }
    
    if ($search) {
        $where .= $wpdb->prepare(" AND question_text LIKE %s", '%' . $wpdb->esc_like($search) . '%');
    }
    
    $questions = $wpdb->get_results("
        SELECT id, question_text, question_type, points, subject
        FROM {$wpdb->prefix}exam_questions 
        WHERE $where
        ORDER BY id DESC
        LIMIT 500
    ");
    
    // Trim question text for display
    foreach ($questions as $q) {
        $q->question_text = wp_trim_words(strip_tags($q->question_text), 20);
    }
    
    wp_send_json_success($questions);
}

// Load questions by subject (for backward compatibility)
add_action('wp_ajax_load_questions_by_subject', 'exam_load_questions_by_subject');
function exam_load_questions_by_subject() {
    global $wpdb;
    
    $subject = sanitize_text_field($_POST['subject']);
    
    $questions = $wpdb->get_results($wpdb->prepare(
        "SELECT id, question_text, question_type, points 
         FROM {$wpdb->prefix}exam_questions 
         WHERE subject = %s 
         ORDER BY id DESC",
        $subject
    ));
    
    // Trim question text for display
    foreach ($questions as $q) {
        $q->question_text = wp_trim_words(strip_tags($q->question_text), 15);
    }
    
    wp_send_json_success($questions);
}

// Clear all exam results
add_action('wp_ajax_clear_exam_results', 'exam_clear_all_results');
function exam_clear_all_results() {
    check_ajax_referer('exam_clear_data', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}exam_results");
    
    wp_send_json_success();
}

// Clear IP limits
add_action('wp_ajax_clear_ip_limits', 'exam_clear_all_limits');
function exam_clear_all_limits() {
    check_ajax_referer('exam_clear_data', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}exam_ip_limits");
    
    wp_send_json_success();
}

// Get exam details for frontend
add_action('wp_ajax_get_exam_details', 'exam_get_details');
add_action('wp_ajax_nopriv_get_exam_details', 'exam_get_details');
function exam_get_details() {
    check_ajax_referer('exam_frontend_nonce', 'nonce');
    
    global $wpdb;
    $exam_id = intval($_POST['exam_id']);
    
    $exam = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_papers WHERE id = %d",
        $exam_id
    ));
    
    if (!$exam) {
        wp_send_json_error(['message' => 'Không tìm thấy đề thi']);
    }
    
    $question_ids = json_decode($exam->question_ids, true);
    $questions = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_questions WHERE id IN (" . implode(',', array_fill(0, count($question_ids), '%d')) . ") ORDER BY FIELD(id, " . implode(',', $question_ids) . ")",
        ...$question_ids
    ));
    
    // Format questions
    foreach ($questions as $q) {
        if ($q->options) {
            $q->options = json_decode($q->options, true);
        }
    }
    
    wp_send_json_success([
        'exam' => $exam,
        'questions' => $questions
    ]);
}

// Get previous results for a user IP
add_action('wp_ajax_get_previous_results', 'exam_get_previous_results');
add_action('wp_ajax_nopriv_get_previous_results', 'exam_get_previous_results');
function exam_get_previous_results() {
    check_ajax_referer('exam_frontend_nonce', 'nonce');
    
    global $wpdb;
    $exam_id = intval($_POST['exam_id']);
    $user_ip = exam_get_user_ip();
    
    $results = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_results 
         WHERE exam_id = %d AND user_ip = %s 
         ORDER BY submit_time DESC",
        $exam_id, $user_ip
    ));
    
    // Get exam info
    $exam = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_papers WHERE id = %d",
        $exam_id
    ));
    
    // Get questions for showing correct answers
    if (!empty($results)) {
        $question_ids = json_decode($exam->question_ids, true);
        $questions = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}exam_questions WHERE id IN (" . implode(',', array_fill(0, count($question_ids), '%d')) . ")",
            ...$question_ids
        ));
        
        // Create question map
        $question_map = [];
        foreach ($questions as $q) {
            $question_map[$q->id] = $q;
        }
        
        // Add question details to results
        foreach ($results as $result) {
            $result->answers_decoded = json_decode($result->answers, true);
            $result->questions = $question_map;
        }
    }
    
    wp_send_json_success([
        'results' => $results,
        'exam' => $exam
    ]);
}

// Upload file for essay question
add_action('wp_ajax_upload_essay_file', 'exam_upload_essay_file');
add_action('wp_ajax_nopriv_upload_essay_file', 'exam_upload_essay_file');
function exam_upload_essay_file() {
    check_ajax_referer('exam_frontend_nonce', 'nonce');
    
    if (!get_option('exam_enable_file_upload', 1)) {
        wp_send_json_error(['message' => 'Upload file đã bị tắt']);
    }
    
    if (empty($_FILES['file'])) {
        wp_send_json_error(['message' => 'Không có file nào được upload']);
    }
    
    $file = $_FILES['file'];
    $max_size = get_option('exam_max_file_size', 5) * 1024 * 1024; // Convert MB to bytes
    $allowed_types = explode(',', get_option('exam_allowed_file_types', 'jpg,jpeg,png,pdf,doc,docx,xls,xlsx'));
    
    // Check file size
    if ($file['size'] > $max_size) {
        wp_send_json_error(['message' => 'File quá lớn. Tối đa ' . get_option('exam_max_file_size', 5) . 'MB']);
    }
    
    // Check file type
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($file_ext, $allowed_types)) {
        wp_send_json_error(['message' => 'Định dạng file không được phép']);
    }
    
    // Use WordPress upload handler
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    
    $upload = wp_handle_upload($file, ['test_form' => false]);
    
    if (isset($upload['error'])) {
        wp_send_json_error(['message' => $upload['error']]);
    }
    
    wp_send_json_success([
        'url' => $upload['url'],
        'file' => $upload['file'],
        'type' => $upload['type']
    ]);
}

// SUBMIT EXAM - Updated logic
add_action('wp_ajax_submit_exam', 'exam_submit_exam_handler');
add_action('wp_ajax_nopriv_submit_exam', 'exam_submit_exam_handler');
function exam_submit_exam_handler() {
    check_ajax_referer('exam_frontend_nonce', 'nonce');

    global $wpdb;

    $exam_id = intval($_POST['exam_id']);
    $answers = json_decode(stripslashes($_POST['answers']), true);
    $start_time = sanitize_text_field($_POST['start_time']);
    $user_ip = exam_get_user_ip();

    // Kiểm tra giới hạn
    $max_attempts = get_option('exam_max_attempts_per_day', 10);
    $attempts_count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}exam_results 
         WHERE user_ip = %s AND exam_id = %d 
         AND submit_time > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
        $user_ip, $exam_id
    ));

    if ($attempts_count >= $max_attempts) {
        wp_send_json_error(['message' => 'Bạn đã vượt quá số lần thi cho phép trong 24h']);
    }

    // Lấy đề thi
    $exam = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_papers WHERE id = %d", 
        $exam_id
    ));

    if (!$exam) {
        wp_send_json_error(['message' => 'Không tìm thấy đề thi']);
    }

    // Lấy câu hỏi
    $question_ids = json_decode($exam->question_ids, true);
    $questions = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}exam_questions WHERE id IN (" . implode(',', array_fill(0, count($question_ids), '%d')) . ")",
        ...$question_ids
    ));

    // Tính điểm
    $total_score = 0;
    $total_points = 0;
    $detailed_results = [];

    foreach ($questions as $q) {
        $total_points += $q->points;
        $user_answer = isset($answers[$q->id]) ? $answers[$q->id] : null;
        $is_correct = false;

        if ($q->question_type === 'essay') {
            // Tự luận luôn cho điểm tối đa
            $total_score += $q->points;
            $is_correct = true;
        } else {
            $correct = json_decode($q->correct_answer, true);
            
            if ($q->question_type === 'true_false') {
                $is_correct = ($user_answer === $correct);
            } elseif ($q->question_type === 'single_choice') {
                $is_correct = ($user_answer === $correct);
            } elseif ($q->question_type === 'multiple_choice') {
                if (is_array($user_answer) && is_array($correct)) {
                    sort($user_answer);
                    sort($correct);
                    $is_correct = ($user_answer === $correct);
                }
            }
            
            if ($is_correct) {
                $total_score += $q->points;
            }
        }

        $detailed_results[$q->id] = [
            'user_answer' => $user_answer,
            'is_correct' => $is_correct,
            'points' => $is_correct ? $q->points : 0
        ];
    }

    // Lưu kết quả vào DB
    $wpdb->insert($wpdb->prefix . 'exam_results', [
        'exam_id' => $exam_id,
        'user_ip' => $user_ip,
        'answers' => json_encode($detailed_results),
        'score' => $total_score,
        'total_points' => $total_points,
        'start_time' => $start_time,
        'submit_time' => current_time('mysql'),
    ]);

    // Cập nhật giới hạn IP
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$wpdb->prefix}exam_ip_limits (user_ip, exam_id, attempt_count, last_attempt)
        VALUES (%s, %d, 1, NOW())
        ON DUPLICATE KEY UPDATE attempt_count = attempt_count + 1, last_attempt = NOW()",
        $user_ip, $exam_id
    ));

    wp_send_json_success([
        'score' => $total_score,
        'total_points' => $total_points,
        'percentage' => round(($total_score / $total_points) * 100, 2),
        'detailed_results' => $detailed_results
    ]);
}

// Helper function
function exam_get_user_ip() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    }
    return $_SERVER['REMOTE_ADDR'];
}
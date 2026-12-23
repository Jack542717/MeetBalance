<?php
// MeetBalance 로그인 상태 확인 API
// Redis에 저장된 세션을 읽어 로그인 여부를 확인한다.

// JSON 형식으로 응답
header('Content-Type: application/json; charset=utf-8');

// GET 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'GET 요청만 허용됩니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 로그인 API와 동일한 세션 이름 사용
session_name('MEETBALANCESESSID');

// Redis에 저장된 세션 불러오기
if (!session_start()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '세션을 확인할 수 없습니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 세션에 로그인 정보가 있는지 확인
if (!empty($_SESSION['logged_in']) && isset($_SESSION['user_id'])) {

    // 로그인된 사용자 정보
    $response = [
        'success' => true,
        'logged_in' => true,
        'user' => [
            'id' => (int) $_SESSION['user_id'],
            'username' => $_SESSION['username']
        ]
    ];

} else {

    // 로그인하지 않은 상태
    $response = [
        'success' => true,
        'logged_in' => false,
        'message' => '로그인이 필요합니다.'
    ];
}

// 세션 읽기 종료
session_write_close();

// 결과를 JSON으로 반환
echo json_encode($response, JSON_UNESCAPED_UNICODE);

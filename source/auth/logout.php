<?php
// MeetBalance 로그아웃 API
// Redis에 저장된 로그인 세션을 삭제한다.

// JSON 형식으로 응답
header('Content-Type: application/json; charset=utf-8');

// POST 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'POST 요청만 허용됩니다.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// 로그인 API와 동일한 세션 이름 사용
session_name('MEETBALANCESESSID');

// Redis에 저장된 기존 세션 불러오기
if (!session_start()) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => '세션을 시작할 수 없습니다.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// 현재 세션에 저장된 로그인 정보 제거
$_SESSION = [];

// 브라우저에 저장된 세션 쿠키 만료
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax'
    ]);
}

// Redis에 저장된 현재 세션 삭제
if (!session_destroy()) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => '로그아웃 처리에 실패했습니다.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// 로그아웃 성공 응답
echo json_encode([
    'success' => true,
    'message' => '로그아웃되었습니다.'
], JSON_UNESCAPED_UNICODE);

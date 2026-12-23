<?php
// MeetBalance 회원가입 API
// 팀장의 아이디와 비밀번호를 MySQL에 저장한다.

// 응답 형식을 JSON으로 설정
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

// JSON 요청 데이터 읽기
$data = json_decode(file_get_contents('php://input'), true);

// 아이디와 비밀번호 가져오기
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';

// 입력값 검증
if (strlen($username) < 4 || strlen($password) < 8) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '아이디는 4자 이상, 비밀번호는 8자 이상이어야 합니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 데이터베이스 연결
require_once __DIR__ . '/db.php';

try {
    // 동일한 아이디가 이미 존재하는지 확인
    $stmt = $pdo->prepare(
        "SELECT id FROM users WHERE username = ?"
    );
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => '이미 사용 중인 아이디입니다.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 비밀번호를 안전하게 해시 처리
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // 회원 정보를 MySQL에 저장
    $stmt = $pdo->prepare(
        "INSERT INTO users (username, password_hash) VALUES (?, ?)"
    );
    $stmt->execute([$username, $passwordHash]);

    // 회원가입 성공 응답
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => '회원가입이 완료되었습니다.'
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    // 상세 SQL 오류는 서버 로그에만 기록
    error_log("Registration failed: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '회원가입 처리 중 오류가 발생했습니다.'
    ], JSON_UNESCAPED_UNICODE);
}

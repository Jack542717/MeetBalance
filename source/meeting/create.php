<?php
// MeetBalance 모임 생성 API
// Redis 세션으로 인증된 모임장만 새로운 모임을 생성할 수 있다.

// 응답 형식을 JSON으로 지정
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

// 인증 서비스와 동일한 세션 이름 사용
session_name('MEETBALANCESESSID');

// Redis에 저장된 로그인 세션 불러오기
session_start();

// 로그인 여부 확인
if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => '로그인이 필요합니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 로그인한 모임장의 사용자 ID를 세션에서 가져온다.
$leaderId = (int) $_SESSION['user_id'];

// 요청 본문에서 JSON 데이터 읽기
$data = json_decode(file_get_contents('php://input'), true);

// JSON 형식 검사
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '올바른 JSON 데이터를 입력해주세요.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 요청 JSON에서 모임 제목과 예상 참가자 수를 추출한다.
$title = trim($data['title'] ?? '');
$expectedCount = filter_var(
    $data['expected_count'] ?? null,
    FILTER_VALIDATE_INT
);

// 모임 제목은 1~100자로 제한하며 빈 제목은 허용하지 않는다.
if ($title === '' || mb_strlen($title, 'UTF-8') > 100) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '회의 제목은 1~100자로 입력해주세요.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 예상 참가자 수는 1~100명 범위의 정수만 허용한다.
if ($expectedCount === false || $expectedCount < 1 || $expectedCount > 100) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '예상 참가자 수는 1~100명이어야 합니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// MySQL 연결
require_once __DIR__ . '/db.php';

try {
    // 초대 코드 충돌에 대비해 최대 10번 재시도
    for ($attempt = 0; $attempt < 10; $attempt++) {

        // 암호학적으로 안전한 6자리 숫자 생성
        $inviteCode = (string) random_int(100000, 999999);

        try {
            // SQL 인젝션을 방지하는 준비된 문장으로 모임을 저장한다.
            $stmt = $pdo->prepare(
                'INSERT INTO meetings
                 (leader_id, title, invite_code, expected_count)
                 VALUES (?, ?, ?, ?)'
            );

            $stmt->execute([
                $leaderId,
                $title,
                $inviteCode,
                $expectedCount
            ]);

            // MySQL이 자동 발급한 신규 모임 ID를 가져온다.
            $meetingId = (int) $pdo->lastInsertId();

            // 생성된 모임 정보와 참가자에게 공유할 초대 코드를 반환한다.
            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => '회의가 생성되었습니다.',
                'meeting' => [
                    'id' => $meetingId,
                    'title' => $title,
                    'invite_code' => $inviteCode,
                    'expected_count' => $expectedCount
                ]
            ], JSON_UNESCAPED_UNICODE);

            exit;

        } catch (PDOException $e) {
            // 중복 키 오류가 아니면 재시도하지 않음
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            // 중복된 초대 코드라면 다시 생성
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
        }
    }

    // 10번 모두 초대 코드가 중복된 경우
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => '초대 코드 생성에 실패했습니다. 다시 시도해주세요.'
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    // 데이터베이스 내부 오류는 서버 로그에만 기록
    error_log('Meeting creation failed: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '회의 생성 중 오류가 발생했습니다.'
    ], JSON_UNESCAPED_UNICODE);
}

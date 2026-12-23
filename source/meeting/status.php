<?php
/**
 * MeetBalance 모임장 전용 참가 현황 조회 API.
 *
 * Redis 세션으로 로그인 상태를 확인하고 모임 소유자 권한을 검증한다.
 * 모임에 등록된 참가자와 출발역 정보를 조회한다.
 * 예상 인원, 현재 인원, 미참가 인원 및 모집 완료 여부를 반환한다.
 */
header('Content-Type: application/json; charset=utf-8');

// HTTP 상태 코드와 JSON 데이터를 반환하고 요청을 종료한다.
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// GET 요청만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(405, [
        'success' => false,
        'message' => 'GET 요청만 가능합니다.'
    ]);
}

// Auth 컨테이너와 Redis 로그인 세션 공유
session_name('MEETBALANCESESSID');
session_start();

if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
    respond(401, [
        'success' => false,
        'message' => '로그인이 필요합니다.'
    ]);
}

// 로그인한 모임장의 ID와 요청받은 모임 ID를 준비한다.
$leaderId = (int) $_SESSION['user_id'];
$meetingId = filter_var(
    $_GET['meeting_id'] ?? null,
    FILTER_VALIDATE_INT
);

// 모임 ID는 1 이상의 정수여야 한다.
if ($meetingId === false || $meetingId === null || $meetingId < 1) {
    respond(400, [
        'success' => false,
        'message' => '올바른 모임 ID를 입력해주세요.'
    ]);
}

// MySQL 데이터베이스 연결을 불러온다.
require_once __DIR__ . '/db.php';

try {
    // 모임 ID와 모임장 ID를 함께 검사하여 다른 사용자의 모임 조회를 차단한다.
    $stmt = $pdo->prepare(
        'SELECT id, title, invite_code, expected_count, final_station_id
         FROM meetings
         WHERE id = ? AND leader_id = ?'
    );
    $stmt->execute([$meetingId, $leaderId]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    // 존재하지 않거나 조회 권한이 없는 모임은 404를 반환한다.
    if (!$meeting) {
        respond(404, [
            'success' => false,
            'message' => '모임을 찾을 수 없거나 조회 권한이 없습니다.'
        ]);
    }

    // 참가자와 출발역 테이블을 JOIN하여 등록 순서대로 조회한다.
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name,
                s.id AS station_id,
                s.name AS station_name,
                s.line AS station_line
         FROM participants p
         JOIN stations s ON p.departure_station_id = s.id
         WHERE p.meeting_id = ?
         ORDER BY p.id ASC'
    );
    $stmt->execute([$meetingId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 조회된 참가자를 프론트엔드에서 사용할 배열 형태로 변환한다.
    $participants = [];

    foreach ($rows as $row) {
        $participants[] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'departure_station' => [
                'id' => (int) $row['station_id'],
                'name' => $row['station_name'],
                'line' => $row['station_line']
            ]
        ];
    }

    // 현재 인원과 예상 인원을 비교하여 모집 진행 상태를 계산한다.
    $currentCount = count($participants);
    $expectedCount = (int) $meeting['expected_count'];

    // 모임 정보와 참가자 목록을 함께 JSON으로 반환한다.
    respond(200, [
        'success' => true,
        'meeting' => [
            'id' => (int) $meeting['id'],
            'title' => $meeting['title'],
            'invite_code' => $meeting['invite_code'],
            'expected_count' => $expectedCount,
            'current_count' => $currentCount,
            'missing_count' => max(0, $expectedCount - $currentCount),
            'is_complete' => $currentCount >= $expectedCount,
            'final_station_id' => $meeting['final_station_id'] === null
                ? null
                : (int) $meeting['final_station_id']
        ],
        'participants' => $participants
    ]);

// DB 조회 실패 시 내부 SQL 오류를 사용자에게 노출하지 않는다.
} catch (PDOException $e) {
    respond(500, [
        'success' => false,
        'message' => '참가 현황 조회 중 오류가 발생했습니다.'
    ]);
}

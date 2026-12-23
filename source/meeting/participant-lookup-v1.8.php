<?php
/**
 * MeetBalance 참가자 개인 조회 API.
 *
 * 참가자가 초대 코드와 개인 조회 코드를 이용해 자신의 등록 정보를 조회한다.
 * 현재 참가 인원과 미참가 인원을 계산하고 장소 확정 상태를 반환한다.
 * 최종 장소가 확정된 경우 지하철역 정보도 함께 제공한다.
 */
header('Content-Type: application/json; charset=utf-8');
// 참가자의 개인 조회 결과가 브라우저 캐시에 저장되지 않도록 한다.
header('Cache-Control: no-store');

// HTTP 상태 코드와 JSON 데이터를 반환하고 요청을 종료한다.
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// 조회 코드를 요청 본문으로 전달하므로 POST만 허용한다.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'POST 요청만 가능합니다.'
    ]);
}

// JSON 요청 본문을 읽고 올바른 형식인지 확인한다.
$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    respond(400, [
        'success' => false,
        'message' => '올바른 JSON 형식이 아닙니다.'
    ]);
}

// 초대 코드와 개인 조회 코드를 추출하고 조회 코드는 대문자로 정규화한다.
$inviteCode = trim((string)($data['invite_code'] ?? ''));
$lookupCode = strtoupper(trim((string)($data['lookup_code'] ?? '')));

// 초대 코드는 숫자 6자리, 개인 조회 코드는 16진수 32자리로 검증한다.
if (!preg_match('/^[0-9]{6}$/', $inviteCode) ||
    !preg_match('/^[A-F0-9]{32}$/', $lookupCode)) {
    respond(400, [
        'success' => false,
        'message' => '초대 코드 또는 개인 조회 코드 형식이 올바르지 않습니다.'
    ]);
}

// 공통 PDO 데이터베이스 연결을 사용한다.
require_once __DIR__ . '/db.php';

try {
    // 참가자, 모임, 출발역, 확정역을 JOIN하여 한 번에 조회한다.
    // 초대 코드와 개인 조회 코드가 모두 일치하는 참가자만 반환한다.
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name,
                m.id AS meeting_id,
                m.title AS meeting_title,
                m.expected_count,
                m.final_station_id,
                s.id AS departure_station_id,
                s.name AS departure_station_name,
                s.line AS departure_station_line,
                fs.name AS final_station_name,
                fs.line AS final_station_line
         FROM participants p
         JOIN meetings m ON p.meeting_id = m.id
         JOIN stations s ON p.departure_station_id = s.id
         LEFT JOIN stations fs ON m.final_station_id = fs.id
         WHERE m.invite_code = ? AND p.lookup_code = ?
         LIMIT 1'
    );

    $stmt->execute([$inviteCode, $lookupCode]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // 일치하는 참가자 정보가 없다면 조회 실패를 반환한다.
    if (!$row) {
        respond(404, [
            'success' => false,
            'message' => '일치하는 참가 정보를 찾을 수 없습니다.'
        ]);
    }

    // 현재 등록 인원을 조회하여 예상 인원과 비교한다.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM participants WHERE meeting_id = ?'
    );
    $stmt->execute([$row['meeting_id']]);

    $currentCount = (int)$stmt->fetchColumn();
    $expectedCount = (int)$row['expected_count'];
    // 최종 장소 ID가 저장되어 있으면 장소가 확정된 상태이다.
    $isConfirmed = $row['final_station_id'] !== null;

    // 참가자 정보, 인원 현황, 모임 상태 및 확정 장소를 JSON으로 반환한다.
    respond(200, [
        'success' => true,
        'participant' => [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'departure_station' => [
                'id' => (int)$row['departure_station_id'],
                'name' => $row['departure_station_name'],
                'line' => $row['departure_station_line']
            ]
        ],
        'meeting' => [
            'id' => (int)$row['meeting_id'],
            'title' => $row['meeting_title'],
            'expected_count' => $expectedCount,
            'current_count' => $currentCount,
            'missing_count' => max(0, $expectedCount - $currentCount),
            'is_complete' => $currentCount >= $expectedCount,
            'is_confirmed' => $isConfirmed,
            // 확정 완료 / 인원 모집 완료 후 확정 대기 / 참가자 모집 중을 구분한다.
            'status' => $isConfirmed
                ? 'confirmed'
                : ($currentCount >= $expectedCount
                    ? 'awaiting_confirmation'
                    : 'waiting_for_participants'),
            'final_station' => $isConfirmed
                ? [
                    'id' => (int)$row['final_station_id'],
                    'name' => $row['final_station_name'],
                    'line' => $row['final_station_line']
                ]
                : null
        ]
    ]);

// 데이터베이스 조회 실패 시 내부 오류 정보를 노출하지 않는다.
} catch (PDOException $e) {
    respond(500, [
        'success' => false,
        'message' => '참가 정보 조회 중 오류가 발생했습니다.'
    ]);
}

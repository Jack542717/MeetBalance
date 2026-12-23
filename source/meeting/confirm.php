<?php
/**
 * MeetBalance 최종 모임 장소 확정 API
 *
 * POST /confirm.php
 * 요청 JSON: {"meeting_id": 1, "station_id": 458}
 *
 * 로그인한 모임장만 해당 모임에 추천된 역을 최종 장소로 확정할 수 있다.
 * 확정된 역 정보는 MySQL meetings 테이블에 저장한다.
 */

header('Content-Type: application/json; charset=utf-8');

// JSON 응답을 일관된 형식으로 반환한다.
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// 장소 확정은 데이터를 변경하므로 POST만 허용한다.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'POST 요청만 가능합니다.'
    ]);
}

// PHP 인증 서버와 동일한 Redis 세션을 사용한다.
session_name('MEETBALANCESESSID');
session_start();

if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
    respond(401, [
        'success' => false,
        'message' => '로그인이 필요합니다.'
    ]);
}

// 로그인한 사용자의 ID를 모임 소유자 확인에 사용한다.
$userId = (int) $_SESSION['user_id'];

// 요청 JSON을 읽고 입력값을 검사한다.
$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    respond(400, [
        'success' => false,
        'message' => '올바른 JSON 형식이 아닙니다.'
    ]);
}

$meetingId = filter_var(
    $data['meeting_id'] ?? null,
    FILTER_VALIDATE_INT
);

$stationId = filter_var(
    $data['station_id'] ?? null,
    FILTER_VALIDATE_INT
);

// 모임 ID와 역 ID가 유효한 양의 정수인지 확인한다.
if ($meetingId === false || $meetingId < 1 ||
    $stationId === false || $stationId < 1) {
    respond(400, [
        'success' => false,
        'message' => '올바른 모임 ID와 역 ID를 입력해주세요.'
    ]);
}

require_once __DIR__ . '/db.php';

try {
    // 모임의 소유자를 확인한다.
    $stmt = $pdo->prepare(
        'SELECT id, leader_id FROM meetings WHERE id = ?'
    );
    $stmt->execute([$meetingId]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$meeting) {
        respond(404, [
            'success' => false,
            'message' => '존재하지 않는 모임입니다.'
        ]);
    }

    // 다른 사용자의 모임 장소를 변경할 수 없도록 차단한다.
    if ((int)$meeting['leader_id'] !== $userId) {
        respond(403, [
            'success' => false,
            'message' => '모임장만 최종 장소를 확정할 수 있습니다.'
        ]);
    }

    // recommendations 테이블을 조회하여 해당 모임의 추천 결과에 포함된 역만 허용한다.
    $stmt = $pdo->prepare(
        'SELECT s.id, s.name, s.line
         FROM recommendations r
         JOIN stations s ON s.id = r.station_id
         WHERE r.meeting_id = ? AND r.station_id = ?
         LIMIT 1'
    );
    $stmt->execute([$meetingId, $stationId]);
    $station = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$station) {
        respond(400, [
            'success' => false,
            'message' => '해당 모임에서 추천된 역만 선택할 수 있습니다.'
        ]);
    }

    // 대표 역과 이름이 같고 700m 이내에 있는 역의 노선을 통합한다.
    // 추천 알고리즘의 동일 역 통합 기준과 일치시킨다.
    $stmt = $pdo->prepare(
        'SELECT DISTINCT line
         FROM stations
         WHERE name = ?
           AND (
             6371 * 2 * ASIN(
               SQRT(
                 POW(SIN(RADIANS(latitude - ?) / 2), 2)
                 + COS(RADIANS(?))
                 * COS(RADIANS(latitude))
                 * POW(SIN(RADIANS(longitude - ?) / 2), 2)
               )
             )
           ) <= 0.7
         ORDER BY line'
    );

    $coordStmt = $pdo->prepare(
        'SELECT latitude, longitude FROM stations WHERE id = ?'
    );
    $coordStmt->execute([$stationId]);
    $coord = $coordStmt->fetch(PDO::FETCH_ASSOC);

    $stmt->execute([
        $station['name'],
        $coord['latitude'],
        $coord['latitude'],
        $coord['longitude']
    ]);

    $lines = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $station['line'] = implode(' / ', $lines);

    // 소유자 권한과 추천 결과 검증을 통과한 역을 최종 모임 장소로 저장한다.
    $stmt = $pdo->prepare(
        'UPDATE meetings SET final_station_id = ? WHERE id = ?'
    );
    $stmt->execute([$stationId, $meetingId]);

    respond(200, [
        'success' => true,
        'message' => '최종 모임 장소가 확정되었습니다.',
        'meeting_id' => $meetingId,
        'final_station' => [
            'id' => (int)$station['id'],
            'name' => $station['name'],
            'line' => $station['line']
        ]
    ]);

} catch (PDOException $e) {
    error_log('Meeting confirmation failed: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => '최종 장소 확정 중 오류가 발생했습니다.'
    ]);
}

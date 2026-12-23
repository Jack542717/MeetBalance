<?php
/**
 * MeetBalance 참가자용 최종 모임 장소 조회 API (기존 참가자 ID 방식)
 *
 * POST /result.php
 * 요청 JSON:
 * {"invite_code":"659274","participant_id":1}
 *
 * 이 API는 invite_code와 participant_id를 사용하는 기존 조회 방식이다.
 * 개인 조회 코드(lookup_code)를 사용하는 participant-lookup-v1.8.php와 구분한다.
 *
 * 참가자의 출발역과 확정된 모임 장소 사이의
 * 직선거리를 Haversine 공식으로 계산한다.
 * 실제 지하철 이동 거리나 대중교통 소요 시간을 의미하지 않는다.
 */

header('Content-Type: application/json; charset=utf-8');

// JSON 응답을 반환하는 공통 함수
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Haversine 공식을 이용한 두 좌표 사이의 구면상 최단거리(km).
// 지구 반지름은 6371km로 가정하고 결과는 소수점 둘째 자리까지 반올림한다.
function haversineKm($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371.0;

    $latDifference = deg2rad($lat2 - $lat1);
    $lonDifference = deg2rad($lon2 - $lon1);

    $a = sin($latDifference / 2) ** 2
       + cos(deg2rad($lat1))
       * cos(deg2rad($lat2))
       * sin($lonDifference / 2) ** 2;

    $a = max(0.0, min(1.0, $a));

    return round(
        2 * $earthRadius * asin(sqrt($a)),
        2
    );
}

// 참가자 정보를 요청 본문으로 받으므로 POST만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'POST 요청만 가능합니다.'
    ]);
}

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    respond(400, [
        'success' => false,
        'message' => '올바른 JSON 형식이 아닙니다.'
    ]);
}

$inviteCode = trim((string)($data['invite_code'] ?? ''));
$participantId = filter_var(
    $data['participant_id'] ?? null,
    FILTER_VALIDATE_INT
);

// 초대 코드와 참가자 ID 검증
if (!preg_match('/^[0-9]{6}$/', $inviteCode)
    || $participantId === false
    || $participantId < 1) {
    respond(400, [
        'success' => false,
        'message' => '올바른 초대 코드와 참가자 ID를 입력해주세요.'
    ]);
}

require_once __DIR__ . '/db.php';

try {
    // 초대 코드에 해당하는 모임 조회
    $stmt = $pdo->prepare(
        'SELECT id, title, final_station_id
         FROM meetings
         WHERE invite_code = ?'
    );
    $stmt->execute([$inviteCode]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$meeting) {
        respond(404, [
            'success' => false,
            'message' => '존재하지 않는 초대 코드입니다.'
        ]);
    }

    // 참가자 ID와 모임 ID를 함께 조회하여 해당 모임에 등록된 참가자인지 확인한다.
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, s.id AS station_id,
                s.name AS station_name, s.line AS station_line,
                s.latitude, s.longitude
         FROM participants p
         JOIN stations s ON s.id = p.departure_station_id
         WHERE p.id = ? AND p.meeting_id = ?'
    );
    $stmt->execute([$participantId, $meeting['id']]);
    $participant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$participant) {
        respond(404, [
            'success' => false,
            'message' => '해당 모임에 등록된 참가자가 아닙니다.'
        ]);
    }

    // 최종 장소가 아직 확정되지 않았다면 거리 계산 없이 대기 상태를 반환한다.
    if ($meeting['final_station_id'] === null) {
        respond(200, [
            'success' => true,
            'is_confirmed' => false,
            'message' => '모임장이 최종 장소를 확정하기 전입니다.',
            'meeting_title' => $meeting['title'],
            'participant_name' => $participant['name']
        ]);
    }

    // 최종 확정된 지하철역의 위치 조회
    $stmt = $pdo->prepare(
        'SELECT id, name, line, latitude, longitude
         FROM stations
         WHERE id = ?'
    );
    $stmt->execute([$meeting['final_station_id']]);
    $finalStation = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$finalStation) {
        respond(500, [
            'success' => false,
            'message' => '확정된 지하철역 정보를 찾을 수 없습니다.'
        ]);
    }

    // 최종 역과 이름이 같고 700m 이내인 역의 노선을 통합한다.
    // Python 추천 알고리즘과 동일한 거리 기준을 사용한다.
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

    $stmt->execute([
        $finalStation['name'],
        $finalStation['latitude'],
        $finalStation['latitude'],
        $finalStation['longitude']
    ]);

    $lines = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $finalStation['line'] = implode(' / ', $lines);

    // 참가자의 출발역과 최종 확정역 좌표로 직선거리(km)를 계산한다.
    $distance = haversineKm(
        (float)$participant['latitude'],
        (float)$participant['longitude'],
        (float)$finalStation['latitude'],
        (float)$finalStation['longitude']
    );

    respond(200, [
        'success' => true,
        'is_confirmed' => true,
        'meeting_title' => $meeting['title'],
        'participant' => [
            'id' => (int)$participant['id'],
            'name' => $participant['name'],
            'departure_station' => [
                'id' => (int)$participant['station_id'],
                'name' => $participant['station_name'],
                'line' => $participant['station_line']
            ]
        ],
        'final_station' => [
            'id' => (int)$finalStation['id'],
            'name' => $finalStation['name'],
            'line' => $finalStation['line']
        ],
        'distance_km' => $distance,
        'distance_type' => 'straight_line'
    ]);

} catch (PDOException $e) {
    error_log('Participant result lookup failed: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => '최종 장소 조회 중 오류가 발생했습니다.'
    ]);
}

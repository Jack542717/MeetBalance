<?php
/**
 * MeetBalance 참가자 등록 API.
 *
 * 로그인 없이 초대 코드로 모임에 참가하는 기능을 제공한다.
 * 입력값과 출발역을 검증하고 모임 정원 내에서 참가자를 등록한다.
 * 동시 요청으로 정원을 초과하지 않도록 DB 트랜잭션과 행 잠금을 사용한다.
 * 등록 성공 시 참가자별 개인 조회 코드를 발급한다.
 */
header('Content-Type: application/json; charset=utf-8');

// HTTP 상태 코드와 JSON 응답을 반환하고 요청 처리를 종료한다.
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// 참가자 등록은 데이터를 변경하므로 POST 요청만 허용한다.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'success' => false,
        'message' => 'POST 요청만 가능합니다.'
    ]);
}

// 요청 본문의 JSON을 연관 배열로 변환한다.
$data = json_decode(file_get_contents('php://input'), true);

// JSON 형식이 잘못되었거나 객체로 해석할 수 없으면 요청을 거부한다.
if (!is_array($data)) {
    respond(400, [
        'success' => false,
        'message' => '올바른 JSON 형식이 아닙니다.'
    ]);
}

// 초대 코드, 참가자 이름, 출발역 ID를 요청 데이터에서 추출한다.
$inviteCode = trim((string)($data['invite_code'] ?? ''));
$name = trim((string)($data['name'] ?? ''));
$stationId = filter_var(
    $data['departure_station_id'] ?? null,
    FILTER_VALIDATE_INT
);

// 초대 코드는 숫자 6자리만 허용한다.
if (!preg_match('/^[0-9]{6}$/', $inviteCode)) {
    respond(400, [
        'success' => false,
        'message' => '초대 코드는 숫자 6자리여야 합니다.'
    ]);
}

// 참가자 이름은 빈 문자열을 허용하지 않으며 최대 50자로 제한한다.
if ($name === '' || mb_strlen($name) > 50) {
    respond(400, [
        'success' => false,
        'message' => '이름은 1~50자로 입력해주세요.'
    ]);
}

// 출발역 ID는 1 이상의 정수여야 한다.
if ($stationId === false || $stationId < 1) {
    respond(400, [
        'success' => false,
        'message' => '올바른 출발역을 선택해주세요.'
    ]);
}

// 공통 PDO 연결 파일을 불러온다.
require_once __DIR__ . '/db.php';

try {
    // 같은 모임에 대한 동시 참가 요청을 직렬화한다.
    $pdo->beginTransaction();

    // 초대 코드에 해당하는 모임 행을 잠가 동시 등록을 순차 처리한다.
    $stmt = $pdo->prepare(
        'SELECT id, title, expected_count
         FROM meetings
         WHERE invite_code = ?
         FOR UPDATE'
    );
    $stmt->execute([$inviteCode]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    // 초대 코드에 해당하는 모임이 없으면 트랜잭션을 취소한다.
    if (!$meeting) {
        $pdo->rollBack();
        respond(404, [
            'success' => false,
            'message' => '존재하지 않는 초대 코드입니다.'
        ]);
    }

    // 해당 모임의 현재 등록 인원을 조회한다.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM participants WHERE meeting_id = ?'
    );
    $stmt->execute([$meeting['id']]);
    $currentCount = (int)$stmt->fetchColumn();
    $stmt->closeCursor();

    // 예상 참가 인원에 도달했다면 추가 등록을 거부한다.
    if ($currentCount >= (int)$meeting['expected_count']) {
        $pdo->rollBack();
        respond(409, [
            'success' => false,
            'message' => '참가 정원이 마감된 모임입니다.'
        ]);
    }

    // 사용자가 선택한 출발역이 실제 역 목록에 존재하는지 확인한다.
    $stmt = $pdo->prepare(
        'SELECT id, name, line FROM stations WHERE id = ?'
    );
    $stmt->execute([$stationId]);
    $station = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$station) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        respond(404, [
            'success' => false,
            'message' => '존재하지 않는 지하철역입니다.'
        ]);
    }

    // 참가자별 무작위 개인 조회 코드 생성
    $lookupCode = strtoupper(bin2hex(random_bytes(16)));

    // 참가자 정보와 개인 조회 코드를 MySQL에 저장한다.
    $stmt = $pdo->prepare(
        'INSERT INTO participants (meeting_id, name, departure_station_id, lookup_code)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$meeting['id'], $name, $stationId, $lookupCode]);

    // 신규 참가자 ID를 확보한 후 트랜잭션을 확정한다.
    $participantId = (int)$pdo->lastInsertId();
    $pdo->commit();

    // 등록 성공 결과와 개인 조회 코드, 출발역 정보를 반환한다.
    respond(201, [
        'success' => true,
        'message' => '모임 참가가 완료되었습니다.',
        'participant' => [
            'id' => $participantId,
            'lookup_code' => $lookupCode,
            'meeting_id' => (int)$meeting['id'],
            'meeting_title' => $meeting['title'],
            'name' => $name,
            'departure_station' => [
                'id' => (int)$station['id'],
                'name' => $station['name'],
                'line' => $station['line']
            ]
        ]
    ]);
// DB 처리 중 오류가 발생하면 진행 중인 트랜잭션을 취소한다.
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(500, [
        'success' => false,
        'message' => '참가자 등록 중 오류가 발생했습니다.'
    ]);
}

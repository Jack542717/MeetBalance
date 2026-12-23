<?php
/**
 * MeetBalance 지하철역 목록 조회 API
 * MySQL에 저장된 지하철역을 이름과 노선순으로 반환한다.
 */

// API 응답을 UTF-8 JSON 형식으로 설정한다.
header('Content-Type: application/json; charset=utf-8');

// 지하철역 목록은 GET 요청으로만 조회할 수 있다.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'GET 요청만 허용됩니다.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 공통 MySQL PDO 연결을 불러온다.
require_once __DIR__ . '/db.php';

try {
    // 모든 역의 ID, 이름, 노선을 이름·노선·ID 오름차순으로 조회한다.
    $stmt = $pdo->query(
        'SELECT id, name, line
         FROM stations
         ORDER BY name ASC, line ASC, id ASC'
    );

    $stations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // JSON에서 역 ID가 문자열이 아닌 정수로 전달되도록 형 변환한다.
    foreach ($stations as &$station) {
        $station['id'] = (int)$station['id'];
    }
    // 참조형 foreach 변수와 마지막 배열 요소의 연결을 해제한다.
    unset($station);

    // 전체 역 개수와 역 목록을 반환한다.
    echo json_encode([
        'success' => true,
        'count' => count($stations),
        'stations' => $stations
    ], JSON_UNESCAPED_UNICODE);

// DB 오류는 서버 로그에 남기고 사용자에게 일반 오류를 반환한다.
} catch (PDOException $e) {
    error_log('Station list failed: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '지하철역 목록을 불러오지 못했습니다.'
    ], JSON_UNESCAPED_UNICODE);
}

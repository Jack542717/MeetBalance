<?php
/**
 * MeetBalance 모임장 전용 모임 목록 조회 API.
 *
 * Redis 공유 세션으로 로그인 상태를 확인한다.
 * 로그인한 모임장이 생성한 모임만 조회하며 참가 인원도 함께 계산한다.
 * 참가자가 아직 없는 모임도 목록에 포함한다.
 */

header('Content-Type: application/json; charset=utf-8');

// HTTP 상태 코드와 JSON 응답을 반환하는 공통 함수.
function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// 모임 목록 조회는 GET 요청만 허용한다.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(405, [
        'success' => false,
        'message' => 'GET 요청만 가능합니다.'
    ]);
}

// 로그인 세션 확인
session_name('MEETBALANCESESSID');
session_start();

if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
    respond(401, [
        'success' => false,
        'message' => '로그인이 필요합니다.'
    ]);
}

// 로그인한 모임장의 ID를 조회 조건으로 사용한다.
$leaderId = (int) $_SESSION['user_id'];

// MySQL 연결에 사용할 공통 PDO 객체를 불러온다.
require_once __DIR__ . '/db.php';

try {
    // LEFT JOIN으로 참가자가 없는 모임도 포함하고 COUNT로 등록 인원을 계산한다.
    $stmt = $pdo->prepare(
        'SELECT
            m.id,
            m.title,
            m.invite_code,
            m.expected_count,
            m.final_station_id,
            m.created_at,
            COUNT(p.id) AS current_count
         FROM meetings m
         LEFT JOIN participants p ON p.meeting_id = m.id
         WHERE m.leader_id = ?
         GROUP BY
            m.id,
            m.title,
            m.invite_code,
            m.expected_count,
            m.final_station_id,
            m.created_at
         ORDER BY m.created_at DESC, m.id DESC'
    );

    $stmt->execute([$leaderId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // DB 조회 결과를 프론트엔드에서 사용할 JSON 구조로 변환한다.
    $meetings = [];

    foreach ($rows as $row) {
        $currentCount = (int) $row['current_count'];
        $expectedCount = (int) $row['expected_count'];

        // 미참가 인원과 모집 완료 여부를 현재 인원 기준으로 계산한다.
        $meetings[] = [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'invite_code' => $row['invite_code'],
            'expected_count' => $expectedCount,
            'current_count' => $currentCount,
            'missing_count' => max(0, $expectedCount - $currentCount),
            'is_complete' => $currentCount >= $expectedCount,
            'final_station_id' => $row['final_station_id'] === null
                ? null
                : (int) $row['final_station_id'],
            'created_at' => $row['created_at']
        ];
    }

    // 모임 개수와 모임별 상세 정보를 반환한다.
    respond(200, [
        'success' => true,
        'count' => count($meetings),
        'meetings' => $meetings
    ]);

// DB 오류는 서버 로그에 기록하고 클라이언트에는 일반 오류만 반환한다.
} catch (PDOException $e) {
    error_log('Meeting list lookup failed: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => '모임 목록 조회 중 오류가 발생했습니다.'
    ]);
}

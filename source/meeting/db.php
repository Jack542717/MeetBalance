<?php
// MeetBalance 데이터베이스 연결 파일
// Docker 네트워크의 MySQL 컨테이너와 PHP 모임 관리 서비스를 연결한다.

// Docker 네트워크에서 MySQL 컨테이너 이름을 주소로 사용
$host = 'mb-db';

// 환경변수에서 데이터베이스 접속 정보 가져오기
$dbname = getenv('MYSQL_DATABASE');

// MySQL 접속 계정과 비밀번호를 환경변수에서 가져온다.
$dbUsername = getenv('MYSQL_USER');
$dbPassword = getenv('MYSQL_PASSWORD');

try {
    // PDO를 이용해 MySQL 데이터베이스 연결
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $dbUsername,
        $dbPassword
    );

    // SQL 오류 발생 시 예외를 발생시키도록 설정
    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // PDO 조회 결과의 기본 형식을 컬럼명 기반 연관 배열로 설정
    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {
    // DB 내부 오류나 비밀번호가 사용자에게 노출되지 않도록 처리
    error_log("Database connection failed: " . $e->getMessage());

    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'message' => '데이터베이스 연결에 실패했습니다.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

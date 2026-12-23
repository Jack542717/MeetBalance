<?php
// MeetBalance 로그인 API
// MySQL에서 회원 정보를 확인하고 Redis에 로그인 세션을 저장한다.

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
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';

// 아이디와 비밀번호 입력 여부 확인
if ($username === '' || $password === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => '아이디와 비밀번호를 입력해 주세요.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// MySQL 연결
require_once __DIR__ . '/db.php';

try {
    // 아이디로 회원 정보 조회
    $stmt = $pdo->prepare(
        "SELECT id, username, password_hash FROM users WHERE username = ?"
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    // 처음 사용하는 아이디라면 계정을 자동 생성한다.
    if (!$user) {
        // 새 계정은 아이디 4자 이상, 비밀번호 8자 이상으로 제한한다.
        if (strlen($username) < 4 || strlen($password) < 8) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => '새 아이디는 4자 이상, 비밀번호는 8자 이상이어야 합니다.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 비밀번호 원문 대신 안전한 해시를 저장한다.
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $insert = $pdo->prepare(
            "INSERT INTO users (username, password_hash) VALUES (?, ?)"
        );

        try {
            $insert->execute([$username, $passwordHash]);
        } catch (PDOException $e) {
            // 동시에 같은 아이디가 생성된 경우 기존 계정을 다시 조회한다.
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }

        $stmt->execute([$username]);
        $user = $stmt->fetch();
    }

    // 기존 계정은 반드시 저장된 비밀번호와 일치해야 한다.
    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => '아이디 또는 비밀번호가 올바르지 않습니다.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Redis에 저장할 PHP 세션 시작
    // Dockerfile에서 Redis를 세션 저장소로 설정해 두었다.
    session_name('MEETBALANCESESSID');

    if (!session_start()) {
        throw new RuntimeException('세션을 시작하지 못했습니다.');
    }

    // 로그인 성공 시 세션 ID를 새로 발급
    session_regenerate_id(true);

    // 로그인한 사용자 정보를 세션에 저장
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['logged_in'] = true;

    // 세션 데이터를 저장
    session_write_close();

    // 로그인 성공 응답
    echo json_encode([
        'success' => true,
        'message' => '로그인에 성공했습니다.',
        'user' => [
            'id' => (int) $user['id'],
            'username' => $user['username']
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    // 내부 오류는 서버 로그에만 기록
    error_log("Login failed: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => '로그인 처리 중 오류가 발생했습니다.'
    ], JSON_UNESCAPED_UNICODE);
}

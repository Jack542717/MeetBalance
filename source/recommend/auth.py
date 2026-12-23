"""
MeetBalance Python 추천 서버의 로그인 인증 모듈.

PHP 인증 서버에서 생성한 로그인 세션을 Redis를 통해 공유한다.

인증 흐름:
1. 브라우저가 MEETBALANCESESSID 쿠키를 전송한다.
2. Python 서버가 Redis에서 해당 세션을 조회한다.
3. PHP 세션 직렬화 형식을 해석한다.
4. 로그인 여부와 사용자 ID를 검증한다.
5. 인증된 사용자 ID를 추천 API에 전달한다.
"""

import re

import phpserialize
import redis
from fastapi import HTTPException, Request

# PHP 인증 서버에서 사용하는 세션 쿠키 이름
SESSION_COOKIE_NAME = "MEETBALANCESESSID"

# PHP Redis 세션 저장소와 동일한 주소를 사용한다.
redis_client = redis.Redis(
    host="mb-redis",
    port=6379,
    decode_responses=False,
    socket_connect_timeout=5,
    socket_timeout=5,
)

# PHP가 발급하는 일반적인 세션 ID 문자만 허용한다.
# Redis 키에 임의의 문자열을 삽입하지 못하도록 제한한다.
SESSION_ID_PATTERN = re.compile(r"^[A-Za-z0-9,-]{16,128}$")


def decode_php_session(raw_session):
    """
    PHP 기본 세션 직렬화 형식(serialize_handler=php)을 해석한다.

    예:
        user_id|i:2;username|s:4:"jack";logged_in|b:1;

    PHP 문자열 길이는 문자 수가 아니라 바이트 수이므로,
    단순한 문자열 분리 대신 phpserialize.loads()를 사용한다.

    각 세션 변수는 '변수명|직렬화된 값' 형태로 연결된다.
    """

    session_data = {}
    position = 0

    while position < len(raw_session):
        # PHP 세션 변수 이름과 직렬화된 값의 경계를 찾는다.
        separator = raw_session.find(b"|", position)

        if separator == -1:
            raise ValueError("PHP 세션 변수 구분자를 찾을 수 없습니다.")

        variable_name = raw_session[position:separator].decode("utf-8")

        # phpserialize.loads()는 하나의 직렬화된 값만 처리하므로,
        # 값의 끝을 찾아야 한다. 현재 로그인 세션은 정수, 문자열,
        # 불리언 값으로 구성되어 있다.
        value_start = separator + 1
        value_type = raw_session[value_start:value_start + 1]

        if value_type in (b"i", b"b", b"d"):
            value_end = raw_session.find(b";", value_start)

            if value_end == -1:
                raise ValueError("PHP 세션 숫자/불리언 값이 올바르지 않습니다.")

            value_end += 1

        elif value_type == b"s":
            # PHP 문자열은 s:바이트길이:"문자열"; 형식이다.
            length_separator = raw_session.find(b':"', value_start)

            if length_separator == -1:
                raise ValueError("PHP 세션 문자열 형식이 올바르지 않습니다.")

            byte_length = int(
                raw_session[value_start + 2:length_separator]
            )

            string_start = length_separator + 2
            string_end = string_start + byte_length

            if raw_session[string_end:string_end + 2] != b'";':
                raise ValueError("PHP 세션 문자열 길이가 올바르지 않습니다.")

            value_end = string_end + 2

        else:
            raise ValueError("지원하지 않는 PHP 세션 값 형식입니다.")

        # PHP 직렬화된 값을 Python 자료형으로 변환한다.
        serialized_value = raw_session[value_start:value_end]
        session_data[variable_name] = phpserialize.loads(
            serialized_value,
            decode_strings=True,
        )

        position = value_end

    return session_data


def get_current_user_id(request: Request):
    """
    요청 쿠키와 Redis 세션을 검증하고 로그인 사용자 ID를 반환한다.

    세션이 없거나 만료되었거나 로그인 정보가 올바르지 않으면
    HTTP 401 Unauthorized를 반환한다.
    """

    session_id = request.cookies.get(SESSION_COOKIE_NAME)

    if not session_id or not SESSION_ID_PATTERN.fullmatch(session_id):
        raise HTTPException(
            status_code=401,
            detail="로그인이 필요합니다.",
        )

    try:
        # PHP Redis 세션의 기본 키 형식은 PHPREDIS_SESSION:<세션ID>이다.
        raw_session = redis_client.get(
            f"PHPREDIS_SESSION:{session_id}"
        )

        if raw_session is None:
            raise HTTPException(
                status_code=401,
                detail="로그인 세션이 없거나 만료되었습니다.",
            )

        session_data = decode_php_session(raw_session)

    except (redis.RedisError, ValueError, UnicodeDecodeError) as error:
        # 세션 파싱 오류나 Redis 장애가 발생하면 인증을 허용하지 않는다.
        raise HTTPException(
            status_code=401,
            detail="로그인 세션을 확인할 수 없습니다.",
        ) from error

    user_id = session_data.get("user_id")
    logged_in = session_data.get("logged_in")

    # bool은 Python에서 int의 하위형이므로 정확한 정수형 여부를 검사한다.
    if (
        logged_in is not True
        or type(user_id) is not int
        or user_id <= 0
    ):
        raise HTTPException(
            status_code=401,
            detail="유효하지 않은 로그인 세션입니다.",
        )

    return user_id

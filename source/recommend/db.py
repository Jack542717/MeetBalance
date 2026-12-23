"""
MeetBalance 추천 서버의 MySQL 연결 모듈.

기존 PHP 인증·모임 서버와 동일한 MySQL 데이터베이스를 사용한다.
DB 접속 정보는 소스 코드에 직접 기록하지 않고 Docker 환경변수로 전달받는다.
"""

import os
import pymysql
from pymysql.cursors import DictCursor


def get_db_connection():
    """
    MySQL 데이터베이스 연결을 생성한다.

    - MYSQL_HOST: Docker 네트워크 내부 DB 컨테이너 이름
    - MYSQL_DATABASE: 사용할 데이터베이스 이름
    - MYSQL_USER: DB 접속 사용자
    - MYSQL_PASSWORD: DB 접속 비밀번호

    DictCursor를 사용하여 조회 결과를 컬럼명 기반 딕셔너리로 반환한다.
    연결을 사용한 뒤에는 호출한 함수에서 반드시 close() 해야 한다.
    """

    return pymysql.connect(
        host=os.environ.get("MYSQL_HOST", "mb-db"),
        port=3306,
        user=os.environ["MYSQL_USER"],
        password=os.environ["MYSQL_PASSWORD"],
        database=os.environ["MYSQL_DATABASE"],
        charset="utf8mb4",
        cursorclass=DictCursor,
        connect_timeout=5,
    )

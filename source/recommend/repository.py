"""
MeetBalance 추천 서비스의 데이터 조회 모듈.

MySQL에서 모임 참가자의 출발역 정보와 전체 후보역 정보를 조회한다.

역할 분리:
- db.py: MySQL 연결 생성
- repository.py: SQL을 이용한 데이터 조회
- distance.py: 두 좌표 사이의 거리 계산
- algorithm.py: 효율성·공정성 추천 순위 계산

이처럼 역할을 분리하면 코드 유지보수와 테스트가 쉬워진다.
"""

from db import get_db_connection


def get_meeting_participants(meeting_id):
    """
    특정 모임에 등록된 참가자와 출발역 좌표를 조회한다.

    participants.departure_station_id와 stations.id를 연결하여
    추천 알고리즘에 필요한 위도·경도를 가져온다.

    meeting_id는 SQL 문자열에 직접 삽입하지 않고
    매개변수로 전달하여 SQL 인젝션을 방지한다.
    """

    connection = get_db_connection()

    try:
        with connection.cursor() as cursor:
            # 참가자 테이블의 출발역 ID를 역 테이블과 연결한다.
            # 유효한 출발역을 등록한 참가자만 추천 데이터에 포함한다.
            cursor.execute(
                """
                SELECT
                    p.id,
                    p.name,
                    s.latitude,
                    s.longitude
                FROM participants AS p
                INNER JOIN stations AS s
                    ON p.departure_station_id = s.id
                WHERE p.meeting_id = %s
                ORDER BY p.id
                """,
                (meeting_id,),
            )

            return cursor.fetchall()

    finally:
        # 조회 성공 여부와 관계없이 DB 연결을 종료한다.
        connection.close()


def get_all_stations():
    """
    추천 후보가 되는 전체 지하철역 정보를 조회한다.

    모든 역의 ID, 이름, 노선, 위도·경도를 가져오며
    결과 순서를 일정하게 유지하기 위해 ID순으로 정렬한다.
    """

    connection = get_db_connection()

    try:
        with connection.cursor() as cursor:
            # 모든 지하철역을 추천 후보로 사용한다.
            # ID순으로 조회하여 후보 데이터의 처리 순서를 일정하게 유지한다.
            cursor.execute(
                """
                SELECT
                    id,
                    name,
                    line,
                    latitude,
                    longitude
                FROM stations
                ORDER BY id
                """
            )

            return cursor.fetchall()

    finally:
        # DB 연결 누수를 방지한다.
        connection.close()


def get_meeting_by_id(meeting_id):
    """
    모임 ID로 모임 정보를 조회한다.

    추천 API에서는 이 함수로 모임 존재 여부와
    로그인 사용자의 모임장 권한을 확인한다.

    SQL 매개변수 바인딩을 사용하여 SQL 인젝션을 방지한다.
    조회 후에는 반드시 DB 연결을 종료한다.
    """
    connection = get_db_connection()

    try:
        with connection.cursor() as cursor:
            # 모임장 권한 확인과 추천 결과 안내에 필요한 정보를 조회한다.
            cursor.execute(
                """
                SELECT
                    id,
                    leader_id,
                    title,
                    expected_count,
                    final_station_id
                FROM meetings
                WHERE id = %s
                """,
                (meeting_id,),
            )

            return cursor.fetchone()

    finally:
        connection.close()


def save_recommendations(meeting_id, recommendations):
    """
    특정 모임의 최신 추천 결과를 MySQL에 저장한다.

    기존 추천 결과를 삭제하고 효율성·공정성 TOP 3를 새로 저장한다.
    모든 작업을 하나의 트랜잭션으로 처리하므로 중간에 오류가 발생하면
    rollback을 통해 이전 추천 결과를 유지한다.
    """
    from db import get_db_connection

    connection = get_db_connection()

    try:
        with connection.cursor() as cursor:
            # 같은 모임의 과거 추천 결과를 제거한다.
            cursor.execute(
                "DELETE FROM recommendations WHERE meeting_id = %s",
                (meeting_id,),
            )

            # 효율성 및 공정성 추천 결과를 각각 저장한다.
            # 추천 기준별로 결과를 구분하여 각각 최대 TOP 3를 저장한다.
            # rank_no에는 각 기준 내 추천 순위를 기록한다.
            for recommend_type in ("efficiency", "fairness"):
                for item in recommendations[recommend_type]:
                    cursor.execute(
                        """
                        INSERT INTO recommendations
                            (meeting_id, station_id, recommend_type,
                             rank_no, total_distance, max_distance)
                        VALUES (%s, %s, %s, %s, %s, %s)
                        """,
                        (
                            meeting_id,
                            item["station_id"],
                            recommend_type,
                            item["rank"],
                            item["total_distance"],
                            item["max_distance"],
                        ),
                    )

        # DELETE와 모든 INSERT를 하나의 트랜잭션으로 처리한다.
        # 전체 작업이 성공한 경우에만 DB에 최종 반영한다.
        connection.commit()

    except Exception:
        # 저장 실패 시 DELETE와 INSERT를 모두 취소한다.
        connection.rollback()
        raise

    finally:
        # 성공·실패 여부와 관계없이 DB 연결을 닫는다.
        connection.close()

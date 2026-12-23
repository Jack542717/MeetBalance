"""
MeetBalance 중간지점 추천 마이크로서비스

주요 역할:
1. 모임 참가자의 출발역 정보를 조회한다.
2. 효율성 및 공정성 기준으로 추천역을 계산한다.
3. 추천 결과를 MySQL 데이터베이스에 저장한다.
4. Redis를 이용해 PHP 인증 서버와 로그인 세션을 공유한다.

제공 API:
- GET /health: 추천 서버 상태 확인
- GET /auth-check: PHP·Python Redis 로그인 세션 공유 확인
- GET /recommend/{meeting_id}: 모임장 권한 확인 후 추천 계산 및 저장
"""

from fastapi import FastAPI

# FastAPI 애플리케이션 생성
# title과 description은 자동 API 문서에도 표시된다.
app = FastAPI(
    title="MeetBalance Recommendation API",
    description="모임 참가자의 출발역을 바탕으로 중간지점을 추천하는 서비스",
    version="1.0.0",
)


@app.get("/health")
def health_check():
    """
    추천 서버의 정상 작동 여부를 확인한다.

    GET /health
    - 로그인 없이 접근할 수 있다.
    - 서버가 실행 중이면 상태와 서비스 이름을 JSON으로 반환한다.
    - 이후 Docker 컨테이너 및 프록시 연결 테스트에 활용한다.
    """
    return {
        "success": True,
        "status": "ok",
        "service": "meetbalance-recommend",
    }


# PHP 인증 서버가 Redis에 저장한 로그인 세션을
# Python FastAPI 서버에서도 읽을 수 있는지 검증하는 API
from fastapi import Depends
from auth import get_current_user_id


@app.get("/auth-check")
def auth_check(user_id: int = Depends(get_current_user_id)):
    """
    로그인 세션이 유효한 경우 사용자 ID를 반환한다.
    로그인하지 않았거나 세션이 만료되면 HTTP 401을 반환한다.
    """
    return {
        "success": True,
        "message": "PHP-Python Redis 세션 공유 성공",
        "user_id": user_id,
    }


# 지하철역 추천에 필요한 DB 조회 및 알고리즘 함수
from fastapi import HTTPException
from repository import (
    get_meeting_by_id,
    get_meeting_participants,
    get_all_stations,
    save_recommendations,
)
from algorithm import recommend_stations


@app.get("/recommend/{meeting_id}")
def get_recommendations(
    meeting_id: int,
    user_id: int = Depends(get_current_user_id),
):
    """
    로그인한 모임장에게 효율성·공정성 TOP 3를 추천한다.

    처리 순서:
    1. Redis 로그인 세션 확인
    2. 모임 존재 여부 확인
    3. 로그인 사용자의 모임장 권한 확인
    4. 참가자 출발역 및 전체 후보역 조회
    5. 효율성·공정성 기준으로 추천역 계산
    6. 추천 결과를 MySQL에 저장
    7. 참가자 충족 여부와 추천 결과를 JSON으로 반환
    """

    # 잘못된 모임 ID 요청 차단
    if meeting_id <= 0:
        raise HTTPException(
            status_code=400,
            detail="올바른 모임 ID를 입력해 주세요.",
        )

    # 모임 존재 여부 확인
    meeting = get_meeting_by_id(meeting_id)

    if meeting is None:
        raise HTTPException(
            status_code=404,
            detail="존재하지 않는 모임입니다.",
        )

    # 다른 사용자가 만든 모임에는 접근할 수 없다.
    if meeting["leader_id"] != user_id:
        raise HTTPException(
            status_code=403,
            detail="해당 모임의 모임장만 추천을 요청할 수 있습니다.",
        )

    # 참가자와 지하철역 데이터 조회
    participants = get_meeting_participants(meeting_id)

    if not participants:
        raise HTTPException(
            status_code=400,
            detail="추천하려면 최소 1명의 참가자가 필요합니다.",
        )

    stations = get_all_stations()

    # 전체 후보역에 대해 추천 순위를 계산한다.
    results = recommend_stations(
        participants,
        stations,
        top_n=3,
    )

    # 계산된 효율성·공정성 TOP 3를 MySQL에 저장한다.
    # 저장 중 오류가 발생하면 repository에서 rollback을 수행한다.
    try:
        save_recommendations(meeting_id, results)
    except Exception:
        raise HTTPException(
            status_code=500,
            detail="추천 결과 저장 중 오류가 발생했습니다.",
        )

    # 예상 참가자 수에 도달하지 않아도 현재 참가자를 기준으로 추천한다.
    # 미참여 인원이 있으면 결과에 경고 문구와 부족 인원수를 포함한다.
    expected_count = meeting["expected_count"]
    current_count = len(participants)

    return {
        "success": True,
        "meeting_id": meeting_id,
        "meeting_title": meeting["title"],
        "expected_count": expected_count,
        "current_count": current_count,
        "missing_count": max(expected_count - current_count, 0),
        "is_complete": current_count >= expected_count,
        "warning": (
            "아직 참여하지 않은 인원이 있어 추천 결과가 변경될 수 있습니다."
            if current_count < expected_count
            else None
        ),
        "recommendations": results,
    }

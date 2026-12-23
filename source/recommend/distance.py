"""
MeetBalance 지하철역 간 직선거리 계산 모듈.

Haversine(하버사인) 공식을 사용하여 지구 표면 위
두 좌표 사이의 최단 구면거리를 킬로미터(km) 단위로 계산한다.

주의:
- 실제 지하철 이동 경로, 소요 시간, 환승 횟수는 반영하지 않는다.
- DB의 latitude, longitude 값을 사용한다.
"""

from math import radians, sin, cos, asin, sqrt

# 지구의 평균 반지름 (단위: km)
EARTH_RADIUS_KM = 6371.0


def calculate_distance(lat1, lon1, lat2, lon2):
    """
    두 지하철역 사이의 직선거리를 계산한다.

    매개변수:
        lat1, lon1: 출발역의 위도와 경도
        lat2, lon2: 후보역의 위도와 경도

    반환값:
        두 역 사이의 구면거리 (km, float)

    계산 순서:
        1. 위도와 경도를 도(degree)에서 라디안으로 변환한다.
        2. 두 지점의 위도·경도 차이를 구한다.
        3. Haversine 공식으로 중심각을 계산한다.
        4. 중심각에 지구 반지름을 곱해 거리를 구한다.
    """

    # MySQL DECIMAL 값도 처리할 수 있도록 float으로 변환
    lat1, lon1, lat2, lon2 = map(
        lambda value: radians(float(value)),
        (lat1, lon1, lat2, lon2),
    )

    # 두 지점 사이의 위도·경도 차이
    delta_lat = lat2 - lat1
    delta_lon = lon2 - lon1

    # Haversine 공식의 중간 계산값
    a = (
        sin(delta_lat / 2) ** 2
        + cos(lat1) * cos(lat2) * sin(delta_lon / 2) ** 2
    )

    # 부동소수점 오차로 a가 1을 초과하지 않도록 보정
    a = min(1.0, max(0.0, a))

    # 두 지점 사이의 중심각 계산
    central_angle = 2 * asin(sqrt(a))

    # 중심각 × 지구 반지름 = 두 지점 사이의 거리
    return EARTH_RADIUS_KM * central_angle

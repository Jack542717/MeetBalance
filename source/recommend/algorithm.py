"""
MeetBalance 중간지점 추천 알고리즘.

동일한 물리적 역을 통합하여 효율성과 공정성을 계산한다.
DB의 기존 역 데이터와 참가자 출발역 ID는 변경하지 않는다.
"""

from distance import calculate_distance


# 동일 역 이름을 가진 데이터의 좌표 허용 거리
# 0.7km 이내인 경우 같은 물리적 역 후보로 묶는다.
STATION_MERGE_DISTANCE_KM = 0.7


def group_stations(stations):
    """
    같은 이름이며 좌표가 가까운 역들을 하나로 통합한다.
    각 역은 기존 그룹의 평균 좌표와 700m 이내일 때 해당 그룹에 포함된다.

    대표 역 ID는 평균 좌표에 가장 가까운 기존 역 ID를 사용한다.
    여러 노선은 하나의 문자열로 합친다.
    """

    station_groups = {}

    # 이름이 같은 역끼리 먼저 분류
    for station in stations:
        name = station["name"].strip()
        station_groups.setdefault(name, []).append(station)

    merged_stations = []

    for name, same_name_stations in station_groups.items():
        clusters = []

        # 입력된 역 순서대로 기존 그룹의 평균 좌표와 거리를 비교한다.
        # 여러 그룹이 조건을 만족하면 가장 가까운 그룹에 배정한다.
        for station in same_name_stations:
            best_cluster = None
            best_distance = float("inf")

            for cluster in clusters:
                distance = calculate_distance(
                    station["latitude"],
                    station["longitude"],
                    cluster["latitude"],
                    cluster["longitude"]
                )

                if (
                    distance <= STATION_MERGE_DISTANCE_KM
                    and distance < best_distance
                ):
                    best_cluster = cluster
                    best_distance = distance

            if best_cluster is None:
                clusters.append({
                    "stations": [station],
                    "latitude": float(station["latitude"]),
                    "longitude": float(station["longitude"])
                })
            else:
                best_cluster["stations"].append(station)

                # 새 역이 포함되면 그룹의 평균 위도·경도를 다시 계산한다.
                members = best_cluster["stations"]

                best_cluster["latitude"] = sum(
                    float(item["latitude"]) for item in members
                ) / len(members)

                best_cluster["longitude"] = sum(
                    float(item["longitude"]) for item in members
                ) / len(members)

        # 통합된 각 역 그룹 처리
        for cluster in clusters:
            members = cluster["stations"]

            # 대표 좌표
            latitude = cluster["latitude"]
            longitude = cluster["longitude"]

            # 대표 좌표에 가장 가까운 기존 역 선택
            representative = min(
                members,
                key=lambda item: calculate_distance(
                    item["latitude"],
                    item["longitude"],
                    latitude,
                    longitude
                )
            )

            # 중복을 제거한 노선 목록
            lines = sorted({
                item["line"] for item in members
            })

            merged_stations.append({
                "id": representative["id"],
                "name": name,
                "line": " / ".join(lines),
                "latitude": float(representative["latitude"]),
                "longitude": float(representative["longitude"]),
                "station_ids": [
                    item["id"] for item in members
                ]
            })

    return merged_stations


def recommend_stations(participants, stations, top_n=3):
    """
    통합된 역을 기준으로 효율성과 공정성 TOP N을 계산한다.
    """

    if not participants:
        raise ValueError(
            "추천하려면 최소 1명의 참가자가 필요합니다."
        )

    if not stations:
        raise ValueError(
            "추천 가능한 지하철역이 없습니다."
        )

    if top_n < 1:
        raise ValueError("추천 개수는 1 이상이어야 합니다.")

    # 동일한 물리적 역 통합
    merged_stations = group_stations(stations)

    candidates = []

    for station in merged_stations:
        raw_distances = []

        participant_distances = []

        for participant in participants:
            distance_km = calculate_distance(
                participant["latitude"],
                participant["longitude"],
                station["latitude"],
                station["longitude"]
            )

            raw_distances.append(distance_km)

            participant_distances.append({
                "participant_id": participant["id"],
                "participant_name": participant["name"],
                "distance_km": round(distance_km, 2)
            })

        # 효율성 평가값은 전체 참가자의 거리 합계이다.
        # 공정성 평가값은 참가자별 거리 중 최댓값이다.
        total_distance = sum(raw_distances)
        max_distance = max(raw_distances)

        candidates.append({
            "station_id": station["id"],
            "station_name": station["name"],
            "station_line": station["line"],
            "station_ids": station["station_ids"],
            "total_distance": round(total_distance, 2),
            "max_distance": round(max_distance, 2),
            "participant_distances": participant_distances,
            "_raw_total": total_distance,
            "_raw_max": max_distance
        })

    # 효율성: 전체 직선거리 합계가 작은 순서로 정렬한다.
    # 동점이면 최대 직선거리, 역 ID 순서로 비교한다.
    # 표시용 반올림 값이 아닌 원본 거리값으로 순위를 결정한다.
    efficiency_sorted = sorted(
        candidates,
        key=lambda item: (
            item["_raw_total"],
            item["_raw_max"],
            item["station_id"]
        )
    )

    # 공정성: 가장 먼 참가자의 직선거리가 작은 순서로 정렬한다.
    # 동점이면 전체 직선거리 합계, 역 ID 순서로 비교한다.
    # 표시용 반올림 값이 아닌 원본 거리값으로 순위를 결정한다.
    fairness_sorted = sorted(
        candidates,
        key=lambda item: (
            item["_raw_max"],
            item["_raw_total"],
            item["station_id"]
        )
    )

    def format_results(sorted_candidates):
        results = []

        for rank, candidate in enumerate(
            sorted_candidates[:top_n], start=1
        ):
            results.append({
                "rank": rank,
                "station_id": candidate["station_id"],
                "station_name": candidate["station_name"],
                "station_line": candidate["station_line"],
                "total_distance": candidate["total_distance"],
                "max_distance": candidate["max_distance"],
                "participant_distances":
                    candidate["participant_distances"]
            })

        return results

    return {
        "efficiency": format_results(efficiency_sorted),
        "fairness": format_results(fairness_sorted)
    }

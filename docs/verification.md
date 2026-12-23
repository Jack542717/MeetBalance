# 구현 검증 기록

## 과제 제출 당시 확인한 내용 (2026년 11월)

아래는 기존 제출 보고서와 구현 검증 별첨 자료에서 확인한 사실을 요약한 내용이다. 과제 문서 전체는 저장소에 포함하지 않으며 주요 시연 화면과 검증 결과를 발췌했다.

| 항목 | 검증 방법 | 기록된 결과 |
| --- | --- | --- |
| Docker 환경 | 컨테이너 목록과 네트워크 구성 조회, 컨테이너 내부 셸 접속 | 서비스별 실행 상태 및 내부 연결 구성 확인 |
| Redis 세션 | 로그인 전후 Redis 키 개수 및 PHP 세션 저장 설정 확인 | 0개에서 1개로 증가. Meeting A/B 모두 같은 Redis 사용 |
| 로드 밸런싱 | 로그인 후 모임 생성 4회, 각 서버의 Apache 로그 비교 | 2026-11-19, A: 2건 / B: 2건 |
| 로그인 유지 | 모임 목록 API를 여러 번 요청하고 서버별 로그 확인 | A/B에서 HTTP 200 확인. 모임 생성 HTTP 201 확인 |
| DB 마운트 | docker inspect로 Mounts 확인 | /var/lib/mysql에 호스트 디렉터리 Bind Mount 확인 |
| 데이터 영속성 | MySQL 재시작 전후 meetings 레코드 수 비교 | 별첨 자료에서 7건 → 7건 |
| Docker Hub 배포 | 서비스 이미지 4종을 가져와 독립 실행 | 원본 제출 자료에서 실행 및 기능 검증 기록 |

소규모 요청에 대한 기능 확인이며, 부하 테스트나 운영 수준 SLA 확인은 아니다.

## 재현 시 확인할 명령

아래 명령은 기존 설치 컨테이너 이름을 기준으로 한다. 로그인 및 모임 생성·조회는 브라우저에서 먼저 수행한다. 실제 세션 ID, 비밀번호, 개인 데이터는 캡처나 공개 자료에 포함하지 않는다.

```bash
docker ps --filter name=mb-dh-final-
docker network inspect meetbalance-dh-final-net
docker exec mb-dh-final-proxy nginx -t
docker exec mb-dh-final-redis redis-cli DBSIZE
docker exec mb-dh-final-meeting-a php -i | grep -E 'session.save_handler|session.save_path'
docker exec mb-dh-final-meeting-b php -i | grep -E 'session.save_handler|session.save_path'
docker logs --since 5m mb-dh-final-meeting-a 2>&1 | grep 'POST /create.php'
docker logs --since 5m mb-dh-final-meeting-b 2>&1 | grep 'POST /create.php'
docker inspect mb-dh-final-db --format '{{json .Mounts}}'
docker exec mb-dh-final-db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" -D"$MYSQL_DATABASE" -Nse "SELECT COUNT(*) FROM meetings"'
```

데이터 영속성을 다시 시험할 경우, 운영 서비스가 아닌 테스트 환경에서 백업 후 DB를 재시작하고 준비 상태가 복구된 뒤 같은 조회를 반복한다. 검증 목적으로 기존 데이터를 삭제하지 않는다.

## 포트폴리오 정리 시 별도로 수행한 확인 (2026.12.23)

- 추천 로직 단위 테스트 4개 통과: Haversine 거리, 동일 역명 근거리 그룹화, 효율성/공정성 순위 차이, 참가자 없음 예외
- 프론트엔드 JavaScript 문법 검사 통과
- Python 추천 소스 AST 구문 검사 통과
- Bash 실행 스크립트 구문 검사 통과
- Docker/ PHP 실행 환경이 없는 작업 환경에서 정적 검사와 순수 Python 테스트를 수행했다. 새 실행 옵션의 이미지 빌드·전체 컨테이너 통합 실행 및 PHP 문법 검사는 아직 수행하지 않았다.

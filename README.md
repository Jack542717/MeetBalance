# MeetBalance — 지하철 기반 모임 중간 지점 추천 서비스

**참가자들의 출발역을 바탕으로 모두에게 효율적이고 공정한 모임 장소를 추천하는 웹 서비스입니다.**

기획부터 프론트엔드, 백엔드, 데이터베이스, 배포 및 검증까지 전 과정을 1인으로 수행한 웹 프로젝트입니다. **Python FastAPI**로 추천 REST API를 구현하고, PHP 인증·모임 관리 서버와 연동했습니다. 8개 Docker 컨테이너로 서비스를 구성하고 Nginx 역방향 프록시, 로드 밸런싱, Redis 세션 공유 및 MySQL 데이터 영속성을 검증했습니다.

| 항목 | 내용 |
| --- | --- |
| 프로젝트 | 가천대학교 컴퓨터공학과 3학년 2학기 클라우드 네이티브 프로젝트 (2026.11) |
| 개발 인원 / 역할 | 1인 · 서비스 기획, 프론트엔드, 백엔드, DB, 컨테이너 구성, 배포 및 검증 |
| 백엔드 핵심 경험 | Python FastAPI 기반 REST API 개발, PHP–Python 간 Redis 세션 공유, 모임장 권한 검증, MySQL 데이터 연동 |
| 인프라 핵심 경험 | **Docker 기반 8개 컨테이너 구성 및 Docker Hub 배포**, Nginx Reverse Proxy·Round Robin 로드 밸런싱, Bind Mount 기반 데이터 영속성, Bash 실행 자동화 |

## 실제 구현 화면

![MeetBalance 과제 제출 당시 메인 홈페이지](docs/images/01-home.png)

*2026년 11월 과제 시연 당시 화면입니다. 2026년 12월 포트폴리오 개선 과정에서 홈 화면을 지하철 노선 이미지와 새 타이포그래피·이용 안내로 리디자인했습니다. 현재 저장소의 새 홈은 `bash start.sh --build`로 실행하며, 아래 과제 시연 화면과 구분됩니다. 새로운 브라우저 캡처는 실행 확인 후 갱신할 예정입니다.*

### 추천 결과 — 서비스의 핵심 기능

![참가자별 거리와 효율성·공정성 TOP 3 추천 결과](docs/images/07-recommendation.png)

| 추천 기준 | 1위 결과 | 전체 거리 합계 | 가장 먼 참가자의 거리 |
| --- | --- | ---: | ---: |
| 효율성 | 공덕역 | 31.47 km | 10.37 km |
| 공정성 | 애오개역 | 32.12 km | 10.35 km |

같은 참가자 데이터라도 추천 기준에 따라 다른 결과가 나옵니다. 위 수치는 과제 시연의 4명 테스트에서 표시된 직선거리이며 실제 지하철 이동시간을 의미하지 않습니다.

### 주요 사용자 흐름

| 모임 생성 | 모임 참여 |
| :---: | :---: |
| <img src="docs/images/03-meeting-create.png" alt="모임장 대시보드 및 생성 화면" width="100%"> | <img src="docs/images/05-participant-join.png" alt="초대 코드와 출발역을 입력하는 참가 화면" width="100%"> |
| 모임 이름과 예상 인원을 입력 | 초대 코드와 출발역을 등록 |
| **모임 생성 완료** | **최종 장소 확정** |
| <img src="docs/images/04-meeting-created.png" alt="모임 생성 완료 및 초대 코드 발급" width="100%"> | <img src="docs/images/08-confirmed.png" alt="추천 장소 공덕역 확정 화면" width="100%"> |
| 초대 코드 발급 및 공유 | 추천 장소 선택 및 저장 |

[로그인 및 참가 결과 등 전체 실행 화면 살펴보기](docs/screenshots.md)

## 1. 프로젝트 배경 및 주요 기능

동아리 모임을 준비하며 참가자의 거주지가 달라 특정 인원에게 이동 부담이 집중되는 문제를 경험했습니다. 단순히 지리적 중간점을 찾기보다 **전체 이동거리의 합을 줄이는 효율성**과 **가장 먼 참가자의 부담을 줄이는 공정성**을 각각 비교하도록 기획했습니다.

- 회원가입·로그인·로그아웃 및 세션 확인
- 모임장이 모임 생성, 초대 코드 공유, 참가 현황 확인
- 참가자가 초대 코드와 출발역을 입력하여 모임 참여
- 지하철역 후보에 대한 효율성·공정성 각각 TOP 3 추천
- 참가자별 거리, 추천 근거 수치 및 미참여 인원 안내
- 모임장의 추천 장소 확정과 참가자의 결과 조회

## 2. 기술 스택

| 영역 | 기술 | 프로젝트에서의 활용 |
| --- | --- | --- |
| Frontend | HTML, CSS, Vanilla JavaScript | 역할별 화면, Fetch 기반 API 호출, 추천 결과 렌더링 |
| Backend — Auth / Meeting | PHP 8.2, Apache | 회원 인증, 모임 생성·참여·조회·확정, PDO 기반 DB 연결 |
| Backend — Recommend | Python 3.11, FastAPI, Uvicorn | 추천 REST API, Haversine 거리 계산, 순위 산출 및 저장 |
| Database | MySQL 8.0 | 사용자·모임·참가자·지하철역·추천 결과 저장 |
| Session | Redis 7, PHP Redis, phpserialize | PHP 로그인 세션을 모임 서버와 Python 추천 서버에서 공유 |
| Infrastructure | Docker, Dockerfile, Docker Hub | 서비스별 이미지 빌드 및 배포, 8개 컨테이너 실행 |
| Networking | Nginx 1.27, Docker bridge network | Reverse Proxy, URL 경로별 라우팅, Round Robin 로드 밸런싱 |
| Data persistence | Docker Bind Mount, SQL 초기화 | MySQL 데이터 외부 저장, 초기 지하철역 784개 레코드 구성 |
| Automation | Bash | 이미지 준비, 네트워크 생성, 초기 DB 확인, 전체 서비스 실행 |

## 3. 시스템 아키텍처

![과제 당시 직접 작성한 MeetBalance Docker 시스템 구성도](docs/images/09-original-architecture.png)

*직접 작성한 Docker 기반 전체 시스템 구성도*

<details>
<summary>단순화한 아키텍처 (Mermaid)</summary>

```mermaid
flowchart TD
    U["사용자 브라우저"] -->|"HTTP :18091"| P["Nginx Reverse Proxy"]
    subgraph NET["Docker 내부 네트워크 · 8개 컨테이너"]
        P -->|"/"| F["Frontend · Nginx"]
        P -->|"/api/auth/"| A["Auth · PHP / Apache"]
        P -->|"/api/meeting/"| M1["Meeting A · PHP / Apache"]
        P -->|"/api/meeting/"| M2["Meeting B · PHP / Apache"]
        P -->|"/api/recommend/"| R["Recommend · FastAPI"]
        A --> D[("MySQL")]
        M1 --> D
        M2 --> D
        R --> D
        A --> S[("Redis 세션")]
        M1 --> S
        M2 --> S
        R --> S
    end
    D -->|Bind Mount| H[("호스트 data 디렉터리")]
```

</details>

- **단일 진입점:** 브라우저는 Nginx 프록시에 접속합니다. 프록시는 URL 경로에 따라 내부 서비스를 선택하며 API 경로 접두사를 제거해 전달합니다.
- **서비스 분리:** 인증·모임 관리 PHP 서버와 추천 Python 서버를 별도 이미지로 구성했습니다.
- **요청 분산:** 동일한 모임 이미지의 두 인스턴스에 요청을 순차 분산하는 Nginx 기본 Round Robin을 사용합니다.
- **세션 공유:** PHP가 Redis에 저장한 로그인 세션을 Meeting A/B와 FastAPI가 검증해, 서버가 변경되어도 인증 상태를 공유합니다.
- **데이터 영속성:** MySQL의 `/var/lib/mysql`을 호스트 데이터 폴더에 연결합니다. DB와 Redis에 별도의 호스트 포트를 게시하지 않습니다.

### 요청 흐름 예시

1. 모임장이 로그인하면 Auth 서버가 MySQL에서 사용자를 확인하고 Redis에 세션을 저장합니다.
2. 브라우저는 발급받은 세션 쿠키를 이후 요청에 전달합니다.
3. 모임 생성·조회 요청은 Nginx를 거쳐 Meeting A 또는 B에 전달됩니다.
4. 추천 요청은 FastAPI에 전달되며, Redis에서 PHP 세션을 읽고 모임장 권한을 확인합니다.
5. FastAPI가 MySQL에서 참가자 출발역과 후보역을 가져와 계산하고, 추천 결과를 저장해 JSON을 반환합니다.

### API 예시 (브라우저 기준)

| Method | Path | 기능 |
| --- | --- | --- |
| POST | `/api/auth/login.php` | 로그인 |
| GET | `/api/meeting/list.php` | 모임 목록 조회 |
| POST | `/api/meeting/create.php` | 모임 생성 |
| POST | `/api/meeting/join-v1.8.php` | 모임 참여 |
| GET | `/api/recommend/health` | 추천 서버 실행 상태 확인 |
| GET | `/api/recommend/auth-check` | PHP·Python 세션 연동 확인 |
| GET | `/api/recommend/recommend/{meeting_id}` | 인증된 모임장의 추천 요청 |
| POST | `/api/meeting/confirm.php` | 추천 장소 확정 |

FastAPI는 OpenAPI 스키마를 자동 생성합니다. 이 프로젝트의 외부 스키마 경로는 `/api/recommend/openapi.json`입니다. Swagger UI 자체의 프록시 경로 호환 설정은 별도로 완료하지 않았습니다.

## 4. 구현 과정에서 해결한 문제

### A. 효율성과 공정성이 서로 다른 결과를 반환하는 문제

Haversine 공식을 바탕으로 참가자의 출발역과 각 후보역 사이 구면거리를 계산합니다.

| 기준 | 산출 방식 | 의미 |
| --- | --- | --- |
| 효율성 | 모든 참가자의 거리 합 최소화 | 전체 이동 부담 감소 |
| 공정성 | 참가자 중 최대 거리 최소화 | 가장 먼 참가자의 부담 완화 |

두 기준으로 후보를 독립적으로 정렬하고 각각 TOP 3를 반환합니다. 순위는 반올림 전 계산값으로 결정합니다.

### B. 환승역 중복으로 인해 추천 결과가 반복되는 문제

지하철역 원본은 노선별로 중복될 수 있습니다. 데이터를 삭제할 경우 참가자의 출발역 ID와 기존 관계가 영향을 받을 수 있어 MySQL 원본 784개 레코드를 유지했습니다. 추천 단계에서만 동일 역명과 그룹 평균 좌표 간 700m 이내 거리 조건을 적용하여 통합하고, 대표 역 ID와 노선 목록을 선정합니다.

### C. PHP와 Python 사이의 로그인 세션 호환 문제

PHP 인증 서버와 Python FastAPI는 서로 다른 실행 환경입니다. 로그인 정보를 개별 서버 메모리·파일에 두는 대신 Redis를 공통 세션 저장소로 구성했습니다. FastAPI는 세션 쿠키의 식별자를 이용해 Redis 데이터를 조회하고 `phpserialize`로 PHP 세션 형식을 해석합니다.

### D. 모임 서버 복제 및 데이터 유지

모임 서버 두 개를 동일한 Docker 이미지로 실행하고, Nginx의 upstream 설정으로 요청을 분산했습니다. 두 모임 서버가 MySQL 및 Redis를 공유하도록 구성했습니다. MySQL 데이터 폴더는 Bind Mount로 호스트에 저장하여 컨테이너 재시작 이후에도 유지되도록 했습니다.

## 5. 실행 및 검증 결과

아래는 과제 당시 제출 보고서와 구현 검증 자료에 기록된 확인 결과입니다.

| 검증 항목 | 기록된 결과 |
| --- | --- |
| 컨테이너 실행 | 8개 컨테이너를 구성하고 Docker Hub 이미지 기반 독립 실행 검증 |
| Nginx 요청 분산 | 인증된 모임 생성 요청 4건 중 Meeting A/B가 각각 2건 처리 (2026.11.19) |
| Redis 세션 공유 | 로그인 이후 세션 키 생성 확인, Meeting A/B 각각 모임 목록 요청 HTTP 200 확인 |
| DB 영속성 | 별첨 검증에서 MySQL 재시작 전후 모임 레코드 7건 유지 확인 |
| 데이터 구성 | 지하철역 784개 레코드 초기화 확인 |

### 실제 인프라 검증 화면

**8개 컨테이너 실행 상태**

![docker ps 실행 결과](docs/images/10-docker-ps.png)

**Redis 세션 저장 및 요청 분산**

![PHP Redis 세션 설정과 세션 생성 결과](docs/images/11-redis-session.png)

![Meeting A와 B가 각각 두 건의 HTTP 201 요청을 처리한 로그](docs/images/12-load-balancing.png)

*과제 당시 실행 결과를 발췌했습니다. 최초 인증된 요청 네 건이 A/B에 각각 두 건씩 분산되었습니다.*

이는 소규모 **기능 검증** 결과이며, 대규모 트래픽 성능·고가용성·운영 안정성 테스트를 의미하지 않습니다. 상세 검증 절차는 [검증 기록](docs/verification.md)을 참고하세요.

## 6. 로컬 실행

**필수 환경:** Docker Engine 또는 Docker Desktop의 Linux 컨테이너 환경(WSL2 포함), Bash, 인터넷 연결, 로컬 18091 포트.

```bash
cd install
cp mysql.env.example mysql.env
# mysql.env를 열어 두 CHANGE_ME_ 비밀번호를 서로 다른 강한 값으로 변경
bash start.sh --build
```

원본 제출 당시 Docker Hub에 등록한 이미지로 실행하려면 `bash start.sh --pull`을 사용할 수 있습니다(해당 이미지에 접근 가능해야 함).

브라우저에서 http://localhost:18091 에 접속합니다. 기본은 로컬 접속 전용입니다. 초기화는 빈 `data/` 폴더에서 최초 한 번 수행되며, 기존 컨테이너나 데이터가 있을 때 스크립트는 중단합니다. 데이터 삭제 없이 기존 컨테이너를 관리하려면 Docker 명령어를 사용하세요.

```bash
docker ps --filter name=mb-dh-final-
curl http://localhost:18091/api/recommend/health
```

### 추천 로직 단위 테스트 (포트폴리오 정리 과정에서 추가)

Python 표준 라이브러리만으로 실행할 수 있습니다. 저장소 루트에서 실행합니다.

```bash
python -m unittest discover -s tests -v
```

## 7. 저장소 구조

```text
MeetBalance/
├── source/
│   ├── front/             # HTML, CSS, JS, Frontend Dockerfile 및 Nginx 설정
│   ├── auth/              # PHP 회원 인증 및 Redis 세션
│   ├── meeting/           # PHP 모임 관리 API
│   └── recommend/         # FastAPI, 추천 알고리즘, 세션 해석 및 DB 접근
├── install/
│   ├── db/init.sql         # DB 스키마와 지하철역 초기 데이터
│   ├── proxy/default.conf  # Nginx 역방향 프록시 및 upstream
│   ├── mysql.env.example  # 환경변수 예시 (실제 비밀번호 제외)
│   └── start.sh           # Docker 실행 자동화
├── docs/
│   ├── images/            # 실제 시연 화면 및 시스템 구성도
│   ├── screenshots.md      # 전체 화면 갤러리
│   └── verification.md     # 과제 검증 결과 및 재현 명령
├── tests/                 # 추천 알고리즘 단위 테스트
├── .gitignore
└── README.md
```

## 8. 한계 및 개선 방향

- 현재 거리는 실제 지하철 이동시간·환승 횟수·운행 노선이 아닌 좌표 간 직선거리입니다.
- 개발 및 수업 시연 환경을 기준으로 구성했습니다. 공개 운영 전 HTTPS, 쿠키 속성, 로그인 정책(데모 자동 가입), 비밀 관리, 권한 및 입력 검증, 장애 대응 등을 강화해야 합니다.
- MySQL·Redis는 단일 인스턴스이며, 컨테이너 2개 구성만으로 서비스 전체의 고가용성이 보장되지는 않습니다.
- 포트폴리오 정리 단계에서 실제 환경변수를 제거하고 로컬 빌드 옵션, 로컬 포트 바인딩, 단위 테스트를 추가했습니다. 백엔드·추천 로직 및 기존 역할별 페이지는 유지하고, 홈 화면의 HTML·홈 전용 CSS·이미지 및 이를 포함하는 프론트엔드 Dockerfile을 개선했습니다. 신규 실행 스크립트의 Docker 통합 실행 검증은 아직 수행하지 않았습니다.

## 데이터 출처

- 제공기관: 서울특별시 교통정책지원시스템(TAIMS), 미래첨단교통과
- 원본: [서울교통빅데이터플랫폼 T Data — 지하철역 좌표정보(지하철역_GEOM, 역사마스터)](https://t-data.seoul.go.kr/dataprovide/trafficdataviewfile.do?data_id=36)
- 이용조건: 공식 제공 페이지의 저작자 표시(BY) 정책에 따라 출처를 표시합니다(2026.12.23 확인).
- 가공 내용: 역명·노선·위도·경도 필드를 추출하여 784개 레코드를 MySQL 초기화용 SQL로 변환했습니다.
- `install/db/init.sql`에는 역 데이터와 초기 스키마만 포함되어 있으며 실제 가입자, 모임, 세션 데이터는 포함하지 않습니다.

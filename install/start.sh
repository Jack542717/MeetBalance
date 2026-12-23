#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")"
# 포트폴리오용 보완: 기본적으로 로컬 PC에서만 접속할 수 있도록 실행
BIND_HOST="${MEETBALANCE_BIND_HOST:-127.0.0.1}"
MODE="${1:---pull}"
if [ "$#" -gt 1 ] || { [ "$MODE" != "--pull" ] && [ "$MODE" != "--build" ]; }; then
  echo "사용법: bash start.sh [--pull|--build]"
  exit 1
fi

command -v docker >/dev/null || { echo "Docker를 먼저 설치하세요."; exit 1; }
docker info >/dev/null 2>&1 || { echo "Docker 실행 권한을 확인하세요."; exit 1; }

for f in mysql.env db/init.sql proxy/default.conf; do
  test -f "$f" || { echo "필수 파일 누락: $f"; exit 1; }
done
if grep -q 'CHANGE_ME_' mysql.env; then
  echo "mysql.env 예시 비밀번호를 서로 다른 강한 비밀번호로 바꿔 주세요."
  exit 1
fi

NAMES="mb-dh-final-db mb-dh-final-redis mb-dh-final-auth mb-dh-final-meeting-a mb-dh-final-meeting-b mb-dh-final-recommend mb-dh-final-front mb-dh-final-proxy"
for name in $NAMES; do
  if docker container inspect "$name" >/dev/null 2>&1; then
    echo "기존 컨테이너 $name 발견. 기존 환경 보호를 위해 중단합니다."
    exit 1
  fi
done

mkdir -p ../data
if [ -n "$(find ../data -mindepth 1 -print -quit)" ]; then
  echo "data 폴더가 비어 있지 않습니다. 새 설치는 빈 데이터 폴더가 필요합니다."
  exit 1
fi

NET=meetbalance-dh-final-net
docker network inspect "$NET" >/dev/null 2>&1 || docker network create "$NET"

for image in mysql:8.0 redis:7-alpine nginx:1.27-alpine; do
  docker pull "$image"
done

AUTH_IMAGE=jack542717/meetbalance-auth:1.3
MEETING_IMAGE=jack542717/meetbalance-meeting:1.9
RECOMMEND_IMAGE=jack542717/meetbalance-recommend:1.7
FRONT_IMAGE=jack542717/meetbalance-front:1.8
if [ "$MODE" = "--build" ]; then
  # 원래 Docker Hub 이미지 태그를 덮어쓰지 않는다.
  AUTH_IMAGE=meetbalance-local/auth:portfolio
  MEETING_IMAGE=meetbalance-local/meeting:portfolio
  RECOMMEND_IMAGE=meetbalance-local/recommend:portfolio
  FRONT_IMAGE=meetbalance-local/front:portfolio
  docker build -t "$AUTH_IMAGE" ../source/auth
  docker build -t "$MEETING_IMAGE" ../source/meeting
  docker build -t "$RECOMMEND_IMAGE" ../source/recommend
  docker build -f ../source/front/Dockerfile.v1.8 -t "$FRONT_IMAGE" ../source/front
else
  for image in "$AUTH_IMAGE" "$MEETING_IMAGE" "$RECOMMEND_IMAGE" "$FRONT_IMAGE"; do
    docker pull "$image"
  done
fi

docker run -d --name mb-dh-final-db --network "$NET" \
  --network-alias mb-db --restart unless-stopped \
  --env-file "$PWD/mysql.env" \
  -v "$PWD/../data:/var/lib/mysql" \
  -v "$PWD/db/init.sql:/docker-entrypoint-initdb.d/01-init.sql:ro" \
  mysql:8.0

echo "MySQL 초기화 대기..."
ready=0
for i in $(seq 1 90); do
  if docker exec mb-dh-final-db sh -c \
    'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" -D"$MYSQL_DATABASE" -Nse "SELECT COUNT(*) FROM stations"' \
    2>/dev/null | grep -qx 784; then
    ready=1
    break
  fi
  sleep 2
done
if [ "$ready" -ne 1 ]; then
  echo "MySQL 초기화 실패. docker logs mb-dh-final-db 확인"
  exit 1
fi

docker run -d --name mb-dh-final-redis --network "$NET" \
  --network-alias mb-redis --restart unless-stopped redis:7-alpine

docker run -d --name mb-dh-final-auth --network "$NET" \
  --network-alias mb-auth --restart unless-stopped \
  --env-file "$PWD/mysql.env" "$AUTH_IMAGE"

docker run -d --name mb-dh-final-meeting-a --network "$NET" \
  --network-alias mb-meeting-test-1.9 \
  --network-alias mb-meeting-test-1.8 \
  --restart unless-stopped --env-file "$PWD/mysql.env" \
  "$MEETING_IMAGE"

docker run -d --name mb-dh-final-meeting-b --network "$NET" \
  --network-alias mb-demo-meeting-b \
  --restart unless-stopped --env-file "$PWD/mysql.env" \
  "$MEETING_IMAGE"

docker run -d --name mb-dh-final-recommend --network "$NET" \
  --network-alias mb-recommend --restart unless-stopped \
  --env-file "$PWD/mysql.env" "$RECOMMEND_IMAGE"

docker run -d --name mb-dh-final-front --network "$NET" \
  --network-alias mb-front-test-1.8 --restart unless-stopped \
  "$FRONT_IMAGE"

docker run -d --name mb-dh-final-proxy --network "$NET" \
  --restart unless-stopped -p "$BIND_HOST:18091:80" \
  -v "$PWD/proxy/default.conf:/etc/nginx/conf.d/default.conf:ro" \
  nginx:1.27-alpine

docker exec mb-dh-final-proxy nginx -t
docker ps --filter name=mb-dh-final-
echo "실행 완료: http://localhost:18091"

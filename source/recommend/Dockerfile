# MeetBalance 중간지점 추천 마이크로서비스
# 기존 PHP 인증·모임 서버와 분리된 Python FastAPI 서버

# Python 3.11 경량 공식 이미지 사용
FROM python:3.11-slim

# 컨테이너 내부 작업 폴더 설정
WORKDIR /app

# Python 패키지 목록 복사
COPY requirements.txt .

# 필요한 패키지 설치 (캐시를 남기지 않아 이미지 크기 절약)
RUN pip install --no-cache-dir -r requirements.txt

# 추천 알고리즘 및 API 소스 코드 복사
COPY . .

# FastAPI 서버가 사용할 내부 포트
EXPOSE 80

# 컨테이너 실행 시 FastAPI 서버 시작
# 0.0.0.0으로 설정하여 다른 Docker 컨테이너에서도 접근 가능
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "80"]

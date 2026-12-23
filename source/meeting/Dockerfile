
# PHP 8.2와 Apache 웹 서버가 포함된 공식 이미지 사용
FROM php:8.2-apache

# MySQL 데이터베이스 연결에 필요한 PHP 확장 설치
RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo_mysql mbstring

# Redis 세션 공유에 필요한 PHP Redis 확장 설치
RUN pecl install redis \
    && docker-php-ext-enable redis

# PHP 세션을 로컬 파일이 아닌 Redis에 저장
RUN echo "session.save_handler = redis" \
    > /usr/local/etc/php/conf.d/redis-session.ini \
    && echo "session.save_path = tcp://mb-redis:6379" \
    >> /usr/local/etc/php/conf.d/redis-session.ini

# PHP 소스 코드가 위치할 작업 폴더
WORKDIR /var/www/html

# 현재 meeting 폴더의 파일을 컨테이너 내부로 복사
COPY . /var/www/html/

# Apache 웹 서버의 내부 포트
EXPOSE 80

# Self-contained snapshot of ONE sprint (WordPress + SQLite + webstore addons).
# Build context = extracted `git archive sprint-N` tree (see scripts/docker-sprints.sh).
FROM php:8.3-cli-alpine
RUN apk add --no-cache bash curl unzip libzip-dev \
 && docker-php-ext-install zip
ARG PORT=8101
ENV PORT=${PORT} SITE_URL=http://127.0.0.1:${PORT} WEBSTORE_TOCHKA_MODE=sandbox
WORKDIR /app
COPY . /app
RUN chmod +x scripts/*.sh \
 && HOST=0.0.0.0 ./scripts/setup-local.sh --no-server --port "${PORT}"
EXPOSE ${PORT}
CMD ["sh","-c","exec php -S 0.0.0.0:${PORT} -t /app/.local-wp/wordpress /app/scripts/wp-router.php"]

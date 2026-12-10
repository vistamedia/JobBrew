# syntax=docker/dockerfile:1
#
# Shared image for the app, queue and scheduler services.
# Decisions 0006 (single Debian image), 0007 (PHP version) and 0008 (Claude Code CLI).

ARG PHP_VERSION=8.5.13
ARG NODE_VERSION=24.24.0
ARG COMPOSER_VERSION=2.11.3

FROM node:${NODE_VERSION}-trixie-slim AS node
FROM composer:${COMPOSER_VERSION} AS composer

FROM php:${PHP_VERSION}-fpm-trixie

# Must match "playwright" in package.json: the browser build is tied to the npm package version.
ARG PLAYWRIGHT_VERSION=1.65.2
ARG CLAUDE_CODE_VERSION=2.1.341
ARG UID=1000
ARG GID=1000

ENV TZ=Europe/Paris \
    PLAYWRIGHT_BROWSERS_PATH=/opt/playwright \
    DISABLE_AUTOUPDATER=1 \
    COMPOSER_HOME=/home/app/.composer \
    PATH=/home/app/.local/bin:${PATH}

# System packages, PHP extensions, and the tools used by backups (mysqldump, sqlite3).
# OPcache is part of the PHP core since 8.5: no extension to install.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      ca-certificates curl git unzip tzdata \
      default-mysql-client sqlite3 \
      libicu-dev libzip-dev \
 && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl pdo_mysql sockets zip \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/* /tmp/pear

# Node.js (Playwright, documentation build) and Composer, copied from their official images.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer /usr/bin/composer /usr/bin/composer

# Chromium for Pest browser tests and PDF generation, with its system libraries.
RUN npx -y playwright@${PLAYWRIGHT_VERSION} install --with-deps chromium \
 && chmod -R a+rX "${PLAYWRIGHT_BROWSERS_PATH}" \
 && rm -rf /var/lib/apt/lists/* /root/.npm

# Unprivileged user that runs every process of the image.
RUN groupadd --gid "${GID}" app \
 && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app

COPY php.ini /usr/local/etc/php/conf.d/zz-jobbrew.ini
COPY entrypoint.sh /usr/local/bin/jobbrew-entrypoint
RUN chmod 755 /usr/local/bin/jobbrew-entrypoint

# Official Claude Code CLI, unmodified, pinned, without auto-update (driver "claude_code", step 5).
USER app
WORKDIR /home/app
RUN curl -fsSL https://claude.ai/install.sh | bash -s "${CLAUDE_CODE_VERSION}" \
 && claude --version

WORKDIR /var/www/html
ENTRYPOINT ["jobbrew-entrypoint"]
CMD ["php-fpm"]

ARG WORDPRESS_IMAGE=wordpress:7.0.2-php8.3-apache
FROM ${WORDPRESS_IMAGE}

ENV WP_CLI_ALLOW_ROOT=true
RUN apt-get update && apt-get install -y --no-install-recommends \
    default-mysql-client curl unzip git less \
    libmariadb-dev-compat libmariadb-dev libzip-dev zlib1g-dev \
    vim rsync zsh ca-certificates && \
    apt-get clean && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo_mysql

# Seed WordPress content from its distribution directory on first startup.
RUN git clone --depth 1 https://github.com/bradt/xdebug-log-filter.git /usr/src/wordpress/wp-content/xdebug-log-filter && \
    git clone --depth 1 https://github.com/schuhwerk/php-error-log-viewer.git /usr/src/wordpress/wp-content/php-error-log-viewer && \
    rm -rf /usr/src/wordpress/wp-content/xdebug-log-filter/.git /usr/src/wordpress/wp-content/php-error-log-viewer/.git
RUN printf "%s\n" "; Path relative to the viewer file." "file_path='../debug.log'" \
    > /usr/src/wordpress/wp-content/php-error-log-viewer/php-error-log-viewer.ini

RUN curl -fsSL https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar -o /usr/local/bin/wp && \
    chmod +x /usr/local/bin/wp && wp --info

RUN curl -fsSL https://raw.githubusercontent.com/ohmyzsh/ohmyzsh/master/tools/install.sh -o /tmp/install-ohmyzsh.sh && \
    RUNZSH=no CHSH=no KEEP_ZSHRC=yes sh /tmp/install-ohmyzsh.sh && \
    rm /tmp/install-ohmyzsh.sh && \
    git clone --depth 1 https://github.com/zsh-users/zsh-syntax-highlighting.git /root/.oh-my-zsh/custom/plugins/zsh-syntax-highlighting && \
    git clone --depth 1 https://github.com/zsh-users/zsh-autosuggestions.git /root/.oh-my-zsh/custom/plugins/zsh-autosuggestions && \
    chsh -s /bin/zsh root

COPY --chown=www-data:www-data files-to-copy/var/www/html/wp-content/plugins/ /usr/src/wordpress/wp-content/plugins/
COPY --chown=www-data:www-data files-to-copy/var/www/html/wp-content/uploads/ /usr/src/wordpress/wp-content/uploads/
COPY --chown=www-data:www-data files-to-copy/var/www/html/wp-content/monitor.config.php /usr/src/wordpress/wp-content/
COPY files-to-copy/root/.zsh_history /root/.zsh_history
COPY files-to-copy/root/.zshrc /root/.zshrc

RUN printf '[client]\nskip-ssl\n' > /etc/mysql/conf.d/local.cnf
RUN printf 'memory_limit=512M\nupload_max_filesize=128M\npost_max_size=128M\n' > /usr/local/etc/php/conf.d/project.ini

# Optional: run after startup when WordPress and its plugins are installed.
# wp language plugin install --all es_ES

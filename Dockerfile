FROM php:8.3-apache

RUN docker-php-ext-install mysqli opcache \
 && (a2dismod -f mpm_event mpm_worker || true) \
 && a2enmod mpm_prefork headers remoteip

COPY docker/veloce.ini /usr/local/etc/php/conf.d/veloce.ini
COPY docker/veloce.conf /etc/apache2/conf-enabled/veloce.conf
COPY . /var/www/html/
RUN chmod +x /var/www/html/docker/mulai.sh

EXPOSE 80
CMD ["/var/www/html/docker/mulai.sh"]

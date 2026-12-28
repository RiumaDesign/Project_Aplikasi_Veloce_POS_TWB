#!/bin/sh
# Dijalankan saat kontainer menyala: pasang database bila masih kosong, lalu nyalakan Apache pada port dari hosting.
set -e
PORT="${PORT:-80}"
# mod_php hanya berjalan dengan mpm_prefork. Di sebagian hosting mpm_event ikut aktif saat kontainer menyala
# ("More than one MPM loaded"), jadi modul lain dilepas di sini.
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
[ -e /etc/apache2/mods-enabled/mpm_prefork.load ] || a2enmod -q mpm_prefork
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
mkdir -p storage/backups storage/logs uploads/produk
chown -R www-data:www-data storage uploads
php app/Console/pasang.php --otomatis
exec apache2-foreground

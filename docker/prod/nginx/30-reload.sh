#!/bin/sh
# Muat ulang Nginx tiap 6 jam agar sertifikat yang diperbarui certbot ikut terpakai.
(while sleep 6h; do nginx -s reload; done) &

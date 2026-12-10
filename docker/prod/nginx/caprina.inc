# Isi server Caprina, dipakai http.conf dan https.conf.
root /app/public;
index index.php;
client_max_body_size 8m;
server_tokens off;

# Aset tanpa nomor versi: selalu cek ulang ke server (ETag), sehingga rilis baru langsung terpakai.
location / {
    include /etc/nginx/headers.inc;
    add_header Cache-Control "no-cache" always;
    try_files $uri /index.php$is_args$args;
}

# Service worker tidak boleh tersimpan di cache HTTP, agar VERSION baru cepat terbaca.
location = /sw.js {
    include /etc/nginx/headers.inc;
    add_header Cache-Control "no-store" always;
}

# Batasi tebakan kata sandi per IP (Auth juga mengunci akun 5 menit setelah 5 kali gagal).
location = /api/v1/auth/login {
    limit_req zone=login burst=5 nodelay;
    limit_req_status 429;
    error_page 429 = @too_many;
    include /etc/nginx/headers.inc;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /app/public/index.php;
    fastcgi_pass app:9000;
}

location @too_many {
    include /etc/nginx/headers.inc;
    default_type application/json;
    return 429 '{"error_code":"429","status":"error","message":"Terlalu banyak percobaan masuk. Coba lagi beberapa menit lagi.","data":[]}';
}

location = /index.php {
    include /etc/nginx/headers.inc;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /app/public/index.php;
    fastcgi_pass app:9000;
}

location ~ \.php$ { return 404; }
location ~ /\. { deny all; }

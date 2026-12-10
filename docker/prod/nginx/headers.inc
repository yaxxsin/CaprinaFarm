# Disertakan di setiap location (add_header di location menimpa milik server). CSP dikirim CodeIgniter (nonce per halaman).
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(self), microphone=(), geolocation=()" always;
add_header Strict-Transport-Security "max-age=31536000" always; # diabaikan browser di HTTP

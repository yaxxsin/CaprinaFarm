-- Dijalankan sekali saat volume DB dev pertama kali dibuat: database tes + ekstensi wajib (erd.md → Konvensi).
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE DATABASE caprina_test OWNER caprina;
\connect caprina_test
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

#!/bin/sh
# Backup harian pg_dump (format custom, bisa dipulihkan per tabel), simpan 14 hari di volume `backups`.
# Salinan ke luar server: layanan `offsite` (rclone) di compose.production.yaml.
set -eu
export PGPASSWORD="$POSTGRES_PASSWORD"
while :; do
  f="/backups/caprina-$(date -u +%Y%m%d-%H%M).dump"
  if pg_dump -h db -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc -f "$f.part"; then
    mv "$f.part" "$f" && echo "backup ok: $f"
  else
    rm -f "$f.part"; echo "backup GAGAL" >&2
  fi
  find /backups -name 'caprina-*.dump' -mtime +14 -delete
  sleep 86400
done

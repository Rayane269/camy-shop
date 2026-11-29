#!/bin/sh
# Sauvegarde quotidienne de PostgreSQL. Garde les 30 dernières sauvegardes.
# Restauration : docker compose exec -T db pg_restore -U camy -d camy --clean < backups\<fichier>.dump
while true; do
  FICHIER="/backups/camy_$(date +%Y%m%d_%H%M).dump"
  if pg_dump -h db -U "${DB_USERNAME:-camy}" -d "${DB_DATABASE:-camy}" -Fc -f "$FICHIER"; then
    echo "Sauvegarde OK : $FICHIER"
    ls -1t /backups/*.dump | tail -n +31 | xargs -r rm --
  else
    echo "ÉCHEC de la sauvegarde"
  fi
  sleep 86400
done

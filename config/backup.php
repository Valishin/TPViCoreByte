<?php

return [
    // Directorio de las copias cifradas (volumen "backups" en producción).
    'path' => env('BACKUP_PATH', '/backups'),

    // Clave PÚBLICA age (age1…). La privada se guarda fuera del mini PC.
    'age_recipient' => env('BACKUP_AGE_RECIPIENT'),

    // Destino rclone (vacío = solo local): "remoto:ruta", con el remoto definido por
    // variables RCLONE_CONFIG_<NOMBRE>_* en el .env (S3 compatible o SFTP).
    'remote' => env('BACKUP_REMOTE'),

    // Retención (por defecto; se cambia en /admin → Copias de seguridad): N diarias, N semanales
    // y N mensuales, además de todas las de las últimas 48 h y la previa a cada actualización
    // (App\Services\Backup\BackupSets). La misma en el equipo, el disco aparte y el remoto.
    'keep' => [
        'daily' => (int) env('BACKUP_KEEP_DAILY', 7),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 12),
    ],

    // Aviso en /admin (y en tpv-estado) si el disco del equipo baja de este % libre.
    'min_free_percent' => (int) env('BACKUP_MIN_FREE_PERCENT', 15),

    // Discos USB para la copia en un disco aparte: los monta el equipo (tpv-disco) en
    // /opt/tpv/host/discos/<UUID>; la app los ve aquí (ficha de cada uno en .info/<UUID>.json).
    'disks_path' => env('BACKUP_DISKS_PATH', '/var/tpv/discos'),

    // Aviso en /admin si la última copia en el disco aparte es más antigua.
    'disk_max_age_hours' => (int) env('BACKUP_DISK_MAX_AGE_HOURS', 48),

    // Aviso en /admin si la última copia remota es más antigua.
    'remote_max_age_hours' => (int) env('BACKUP_REMOTE_MAX_AGE_HOURS', 48),
];

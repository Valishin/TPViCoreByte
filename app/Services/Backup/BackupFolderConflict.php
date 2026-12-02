<?php

namespace App\Services\Backup;

use RuntimeException;

/** La carpeta de copias (disco o remoto) tiene el equipo.json de otro equipo: no se toca. */
class BackupFolderConflict extends RuntimeException {}

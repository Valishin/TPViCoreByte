<?php

namespace App\Services\Updates;

use RuntimeException;

/** La actualización ya está pedida o en marcha: no se acepta posponer, cancelar vacíos ni otra copia. */
class UpdateInProgressException extends RuntimeException {}

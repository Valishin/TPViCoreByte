<?php

namespace App\Enums;

/** Elementos decorativos del plano (no se pueden seleccionar en caja). */
enum FixtureKind: string
{
    case Counter = 'barra';
    case Wall = 'pared';
    case Door = 'puerta';
    case Column = 'columna';
    case Plant = 'planta';
    case Umbrella = 'sombrilla';
    case Kitchen = 'cocina';
    case Label = 'etiqueta';
}

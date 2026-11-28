<?php

namespace App\Support;

/**
 * Lugar único de las etiquetas de sacramento y de nivel que muestran las pantallas de Secretaría
 * («Primera comunión · Primer nivel»). El esquema (`niveles.sacramento`) solo admite estos dos valores.
 */
final class Sacramentos
{
    public const ETIQUETAS = ['primera_comunion' => 'Primera comunión', 'confirmacion' => 'Confirmación'];

    public static function etiqueta(?string $sacramento): ?string
    {
        return $sacramento === null ? null : (self::ETIQUETAS[$sacramento] ?? null);
    }

    /** «Primera comunión · Primer nivel», o solo el nombre del nivel si no tiene un sacramento conocido. */
    public static function etiquetaNivel(?string $sacramento, ?string $nivel): string
    {
        $etiqueta = self::etiqueta($sacramento);

        return $etiqueta !== null ? $etiqueta.' · '.$nivel : (string) $nivel;
    }
}

<?php

namespace App\Enums;

enum SupplierDocumentSource: string
{
    case Xml = 'xml';
    case Pdf = 'pdf';
    case Image = 'image';

    public function label(): string
    {
        return match ($this) {
            self::Xml => 'XML CFDI',
            self::Pdf => 'PDF',
            self::Image => 'Imagen',
        };
    }
}

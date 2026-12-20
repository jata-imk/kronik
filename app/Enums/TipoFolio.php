<?php

namespace App\Enums;

enum TipoFolio: string
{
    case Solicitud = 'solicitud';
    case Contrato = 'contrato';
    case Credito = 'credito';
    case Recibo = 'recibo';
    case Oferta = 'oferta';
    case Cotizacion = 'cotizacion';

    public function codigo(): string
    {
        return match ($this) {
            self::Oferta => 'OFE', self::Solicitud => 'SOL', self::Contrato => 'CTO', self::Credito => 'CRE', self::Recibo => 'REC', self::Cotizacion => 'COT',
        };
    }

    public function modelo(): string
    {
        return match ($this) {
            self::Solicitud => \App\Models\Solicitud::class, self::Contrato => \App\Models\SolicitudPaquete::class,
            self::Credito => \App\Models\Credito::class, self::Recibo => \App\Models\CreditoPago::class,
            self::Oferta,self::Cotizacion => \App\Models\Cotizacion::class,
        };
    }
}

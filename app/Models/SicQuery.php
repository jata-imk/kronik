<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SicQuery extends Model
{
    use HasFactory;

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class);
    }

    protected $table = 'sic_queries';

    protected $hidden = ['response_data', 'mensaje_error', 'idempotency_key', 'payload_hash', 'identidad_hash', 'consentimiento_hash'];

    protected $fillable = [
        'cliente_id',
        'sic_id',
        'sic_api_id',
        'fecha_consulta',
        'status',
        'mensaje_error',
        'response_data',
        'escenario_clave', 'escenario_version', 'procedencia',
        'ambiente', 'estado_operacion', 'actor_id', 'team_id', 'sucursal_id', 'consentimiento_id',
        'solicitud_revision_id', 'idempotency_key', 'payload_hash', 'identidad_hash', 'consentimiento_hash', 'http_status',
    ];

    protected $casts = [
        'response_data' => 'json',
        'fecha_consulta' => 'datetime',
    ];

    public function sic()
    {
        return $this->belongsTo(Sic::class);
    }

    public function api()
    {
        return $this->belongsTo(SicApi::class, 'sic_api_id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function results()
    {
        return $this->hasMany(SicQueryResult::class);
    }

    public function evidencias()
    {
        return $this->hasMany(SicEvidencia::class);
    }

    public function solicitudRevision()
    {
        return $this->belongsTo(SolicitudRevision::class, 'solicitud_revision_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cliente extends Model
{
    use HasFactory;

    protected $table = 'clientes';

    protected $hidden = ['persona_id'];

    protected $fillable = [
        'nombre_comercial',
        'primer_nombre',
        'segundo_nombre',
        'apellido_paterno',
        'apellido_materno',

        'fecha_nacimiento',
        'pais_nacimiento_id',
        'telefono_codigo_pais',
        'telefono',
        'email',
        'sexo',
        'ocupacion',
        'actividad_economica',
        'ingresos_mensuales',
        'egresos_mensuales',
        'origen_recursos',
        'sucursal_id',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'datetime',
        'ingresos_mensuales' => 'decimal:2',
        'egresos_mensuales' => 'decimal:2',
    ];

    public function esMoral(): bool
    {
        return $this->datosFiscales?->tipo_persona === 'moral';
    }

    public function ocultarDatosPersonalesLegados(): self
    {
        if ($this->esMoral()) {
            $this->datosFiscales->makeHidden('curp');
            $this->makeHidden(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno',
                'sexo', 'fecha_nacimiento', 'pais_nacimiento_id', 'paisNacimiento', 'ocupacion']);
        }

        return $this;
    }

    public function scopeConRazonSocial(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->addSelect(['razon_social' => ClienteDatosFiscales::select('razon_social')
            ->whereColumn('cliente_id', 'clientes.id')->where('tipo_persona', 'moral')->orderBy('id')->limit(1)]);
    }

    public function denominacion(): string
    {
        if ($this->esMoral()) {
            return trim((string) $this->datosFiscales->razon_social) ?: "Empresa #{$this->id} · Razón social pendiente";
        }

        return implode(' ', array_filter($this->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno'])));
    }

    public function paisNacimiento()
    {
        return $this->belongsTo(Pais::class, 'pais_nacimiento_id');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function datosFiscales()
    {
        return $this->hasOne(ClienteDatosFiscales::class);
    }

    public function direcciones()
    {
        return $this->morphMany(Direccion::class, 'entidad', 'entidad_tipo', 'entidad_id');
    }

    public function sicQueries()
    {
        return $this->hasMany(SicQuery::class);
    }

    public function documentos()
    {
        return $this->hasMany(ClienteDocumento::class);
    }

    public function referencias()
    {
        return $this->hasMany(ClienteReferencia::class);
    }

    public function vinculos()
    {
        return $this->hasMany(ClienteVinculo::class);
    }

    public function vinculosEntrantes()
    {
        return $this->hasMany(ClienteVinculo::class, 'cliente_vinculado_id');
    }

    public function garantias()
    {
        return $this->hasMany(ClienteGarantia::class);
    }

    public function consentimientosSic()
    {
        return $this->hasMany(ClienteConsentimientoSic::class);
    }

    public function documentosGenerados()
    {
        return $this->hasMany(DocumentoGenerado::class);
    }
}

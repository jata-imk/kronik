<?php

namespace App\Services;

use App\Exceptions\AuditoriaIdentidadNoDisponible;
use App\Models\Cliente;
use App\Models\Persona;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\ActivityLogStatus;

class ClienteIdentidadService
{
    private const ORIGEN_CONTACTO = 'expediente_cliente';

    public function exigirAuditoriaTransaccional(): void
    {
        if (app(ActivityLogStatus::class)->disabled()) {
            throw new AuditoriaIdentidadNoDisponible('Activa ACTIVITY_LOGGER_ENABLED y renueva el caché de configuración antes de reintentar.');
        }
        $conexion = DB::getDefaultConnection();
        if ((config('activitylog.database_connection') ?: $conexion) !== $conexion) {
            throw new AuditoriaIdentidadNoDisponible('Configura ACTIVITY_LOGGER_DB_CONNECTION para usar la misma conexión que clientes y renueva el caché de configuración antes de reintentar.');
        }
    }

    /** El cliente debe estar bloqueado o haberse creado en la transacción actual. */
    public function sincronizar(Cliente $cliente): ?bool
    {
        ContactoComercial::bloquear();
        $persona = Persona::where('cliente_origen_id', $cliente->id)->first();
        if ($cliente->persona_id !== null && $cliente->persona_id != $persona?->id) {
            return null;
        }
        if ($persona && Cliente::where('persona_id', $persona->id)->whereKeyNot($cliente->id)->exists()) {
            return null;
        }

        $persona ??= new Persona;
        $persona->forceFill(['cliente_origen_id' => $cliente->id])->fill($this->identidad($cliente));
        $cambio = $persona->isDirty();
        if ($cambio) {
            $persona->save();
        }

        $contactos = $this->contactos($cliente);
        foreach ($this->contactosLegados($persona) as $actual) {
            if (! isset($contactos[$actual->tipo])) {
                $actual->delete();
                $cambio = true;
            }
        }
        foreach ($contactos as $tipo => $datos) {
            $contacto = $persona->contactos()->firstOrNew(['origen' => self::ORIGEN_CONTACTO, 'tipo' => $tipo]);
            $contacto->fill($datos + ['clave_busqueda' => ContactoComercial::clave($tipo, $datos['valor'], $datos['codigo_pais'])]);
            if ($contacto->isDirty()) {
                $contacto->save();
                $cambio = true;
            }
        }

        if ($cliente->persona_id === null) {
            Cliente::withoutTimestamps(fn () => $cliente->forceFill(['persona_id' => $persona->id])->saveQuietly());

            $cambio = true;
        }
        SucursalesPersona::responsable($cliente);

        return $cambio;
    }

    public function coincide(Cliente $cliente): bool
    {
        $persona = $cliente->persona;
        if (! $persona || $persona->cliente_origen_id != $cliente->id
            || $persona->only(['tipo_persona', 'nombre']) !== $this->identidad($cliente)) {
            return false;
        }

        return $this->contactosLegados($persona)->mapWithKeys(fn ($contacto) => [
            $contacto->tipo => $contacto->only(['valor', 'codigo_pais']),
        ])->all() === $this->contactos($cliente);
    }

    public function retirarCopia(Cliente $cliente): void
    {
        if ($cliente->persona_id !== null) {
            SucursalesPersona::retirarResponsabilidad($cliente);
            $persona = Persona::whereKey($cliente->persona_id)->where('cliente_origen_id', $cliente->id)->first();
            if ($persona && (\App\Models\CapturaComercial::where('persona_id', $persona->id)->exists()
                || DB::table('solicitud_participantes')->where('persona_id', $persona->id)->exists()
                || DB::table('cliente_participaciones')->where('persona_id',$persona->id)->exists())) {
                $persona->contactos()->where('origen', self::ORIGEN_CONTACTO)->delete();
                $persona->forceFill(['cliente_origen_id' => null])->save();
            } else {
                $persona?->delete();
            }
        }
    }

    private function identidad(Cliente $cliente): array
    {
        // El esquema legado admite más de una fila fiscal. Una clasificación contradictoria queda indeterminada.
        $fiscales = $cliente->datosFiscales()->get(['tipo_persona', 'razon_social']);
        $tipos = $fiscales->pluck('tipo_persona')->unique();
        $tipo = $tipos->count() === 1 && in_array($tipos->first(), ['fisica', 'moral'], true) ? $tipos->first() : null;

        $partes = $cliente->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno']);
        $nombres = array_map(fn ($parte) => trim((string) $parte), $partes);
        $nombre = implode(' ', array_filter($nombres, fn ($parte) => $parte !== ''));
        if ($tipo === 'moral') {
            $razones = $fiscales->pluck('razon_social')->filter(fn ($valor) => filled($valor))->unique();
            $nombre = $razones->count() === 1 ? trim($razones->first()) : '';
        }

        return ['tipo_persona' => $tipo, 'nombre' => $nombre !== '' ? $nombre : null];
    }

    private function contactos(Cliente $cliente): array
    {
        $contactos = [];
        if (filled($cliente->email)) {
            $contactos['email'] = ['valor' => $cliente->email, 'codigo_pais' => null];
        }
        if (filled($cliente->telefono)) {
            $contactos['telefono'] = ['valor' => $cliente->telefono, 'codigo_pais' => $cliente->telefono_codigo_pais];
        }

        return $contactos;
    }

    private function contactosLegados(Persona $persona)
    {
        return $persona->contactos()->where('origen', self::ORIGEN_CONTACTO)->orderBy('tipo')->get();
    }
}

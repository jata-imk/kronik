<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RenovacionEconomicaService
{
    public function __construct(private ConfiguracionExpedienteService $config, private FechaEmpresa $fecha) {}

    public function datos(Cliente $cliente): array
    {
        return $cliente->only(['actividad_economica', 'ingresos_mensuales', 'egresos_mensuales', 'origen_recursos', ...($cliente->esMoral() ? [] : ['ocupacion'])]);
    }

    public function version(Cliente $cliente): string
    {
        return hash_hmac('sha256', json_encode([$cliente->id, $this->datos($cliente), DB::table('cliente_renovaciones')->where('cliente_id', $cliente->id)->max('id')], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function historial(Cliente $cliente): array
    {
        return DB::table('cliente_renovaciones')->where('cliente_id', $cliente->id)->latest('id')->get(['id', 'actor_id', 'datos', 'confirmada', 'vence', 'configuracion'])
            ->map(fn ($r) => ['datos' => Crypt::decrypt($r->datos)] + (array) $r)->all();
    }

    public function confirmar(Cliente $cliente, array $data): void
    {
        DB::transaction(function () use ($cliente, $data) {
            $c = Cliente::lockForUpdate()->findOrFail($cliente->id);
            Gate::authorize('update', $c);
            $actor = auth()->user();
            $tabla = DB::table('cliente_renovaciones');
            $previo = (clone $tabla)->where('operacion', $data['operacion'])->first();
            if ($previo && $previo->cliente_id == $c->id && $previo->actor_id == $actor->id) {
                return;
            }
            $reglas = $this->config->leer();
            if ($previo || ! hash_equals($this->version($c), $data['version_perfil']) || $reglas['numero'] != (int) $data['configuracion']) {
                throw ValidationException::withMessages(['perfil' => 'El perfil o la configuración cambiaron. Actualiza el expediente antes de confirmar.']);
            }
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $c->fill(array_intersect_key($data, $this->datos($c)));
            $datos = $this->datos($c);
            if (! collect($datos)->contains(fn ($valor) => filled($valor))) {
                throw ValidationException::withMessages(['perfil' => 'Registra al menos un dato económico antes de confirmar.']);
            }
            $cambio = $c->isDirty();
            if ($cambio) {
                $c->save();
            }
            $dia = $this->fecha->hoy()->toDateString();
            $plazo = $reglas[$c->esMoral() ? 'moral' : 'fisica'];
            $id = $tabla->insertGetId(['cliente_id' => $c->id, 'actor_id' => $actor->id, 'team_id' => $actor->current_team_id, 'sucursal_id' => $c->sucursal_id,
                'datos' => Crypt::encrypt($datos), 'confirmada' => $dia, 'vence' => $plazo ? $this->config->hasta($dia, $plazo) : null,
                'configuracion' => $reglas['numero'], 'operacion' => $data['operacion'], 'created_at' => now()]);
            $this->config->auditar($cambio ? ActivityEvent::EconomicRenewed : ActivityEvent::EconomicConfirmed, $c, $actor, 'cliente_renovacion', $id);
        });
    }
}

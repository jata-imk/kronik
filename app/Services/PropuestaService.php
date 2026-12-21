<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\OperacionEmpresa;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\OriginacionPolitica;
use App\Models\Persona;
use App\Models\Propuesta;
use App\Models\User;
use App\Services\Credito\EvidenciaFinanciera;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PropuestaService
{
    public function __construct(private CotizacionService $cotizaciones, private FechaEmpresa $fecha, private EvidenciaFinanciera $finanzas) {}

    public function preparar(array $data, User $actor, bool $guardar): array|Propuesta
    {
        Gate::forUser($actor)->authorize('create', Cotizacion::class);

        return DB::transaction(function () use ($data, $actor, $guardar) {
            $actual = User::lockForUpdate()->findOrFail($actor->id);
            $s = (int) $actual->current_sucursal_id;
            if (array_map('intval', $data['contexto']) !== [(int) $actual->current_team_id, $s]
                || $actual->current_team_id != $actor->current_team_id || $s != $actor->current_sucursal_id
                || ! $s || ! $actual->operaEnSucursal($s) || ! $actual->sucursales()->whereKey($s)->exists()) {
                $this->error('Cambió el contexto operativo. Revisa el equipo y la sucursal.');
            }
            app(EmpresaOperacionService::class)->exigir(OperacionEmpresa::Documentar, $actor);
            if ($guardar && ($previa = Propuesta::where('creada_por', $actor->id)->where('clave_creacion', $data['clave_creacion'])->first())) {
                if ($previa->sucursal_id != $s || $previa->team_id != $actual->current_team_id || ! hash_equals($previa->snapshot_hash, $data['huella']) || $previa->snapshot['entrada'] !== Arr::except($data, 'huella')) {
                    $this->error('Esta clave ya corresponde a otra propuesta. Actualiza la página.');
                }

                return $previa;
            }
            $v = $this->cotizaciones->productoDisponible($data['producto_version_id'], $guardar);
            $p = OriginacionPolitica::where('producto_version_id', $v->id)->latest('numero')->when($guardar, fn ($q) => $q->lockForUpdate())->first();
            $dias = $p?->condiciones['reserva_dias'] ?? null;
            if (! $dias) {
                $this->error('Solicita configurar los días de reserva en la política de esta versión. Puedes emitir una cotización informativa.');
            }
            if (isset($data['antecedente_id'])) {
                $cot = Cotizacion::findOrFail($data['antecedente_id']);
                Gate::forUser($actor)->authorize('view', $cot);
                abort_unless($cot->sucursal_id == $s, 403);
                if ($cot->producto_version_id != $v->id) {
                    $this->error('La versión debe coincidir con la cotización de origen.');
                }
            }
            if (isset($data['anterior_id'])) {
                $anterior = Propuesta::visibles($actor)->where('sucursal_id', $s)->findOrFail($data['anterior_id']);
                if ($anterior->antecedente_id != ($data['antecedente_id'] ?? null)) {
                    $this->error('Cambió la cotización de origen.');
                }
            }
            $dest = $this->cotizaciones->resolverDestinatario($data, $actor, $s);
            $persona = Persona::find($dest['persona_id']);
            if (! $persona || ! in_array($persona->tipo_persona, ['fisica', 'moral'], true) || $dest['snapshot']['tipo_persona'] !== $persona->tipo_persona) {
                $this->error('Selecciona una persona confirmada. Puedes emitir una cotización informativa sin ella.');
            }
            if ($persona->tipo_persona === 'moral') {
                if (! app(RequisitosOperacionService::class)->habilitada($p->condiciones) || blank($persona->nombre)) {
                    $this->error('Para ofertar a una empresa se necesita razón social y una política PM de evaluación manual habilitada en QA.');
                }
                $data['nombre_visible_pdf'] = $persona->nombre;
                $data['mostrar_nombre_pdf'] = true;
            }
            if (isset($anterior) && $anterior->persona_id != $persona->id) {
                $this->error('Para cambiar de destinatario inicia una propuesta independiente.');
            }
            abort_unless(DB::table('persona_sucursal')->where('persona_id', $persona->id)->where('sucursal_id', $s)->exists()
                || Cliente::where('persona_id', $persona->id)->where('sucursal_id', $s)->exists(), 403);
            try {
                $calc = $this->cotizaciones->calcularEscenario($v, ['incluir_impuestos' => true] + $data);
                $fin = $this->finanzas->crear($v, $calc['condiciones'], array_map('intval', $data['comisiones_opcionales'] ?? []));
                $this->finanzas->validarFiscalidad($fin['producto_efectivo']);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages($e->errors() + ['propuesta' => 'Revisa el escenario y la configuración fiscal del producto. Puedes cotizar sin proyección de impuestos.']);
            }
            if (! $calc['fiscalidad_completa']) {
                $this->error('Solicita completar la fiscalidad del producto. Puedes emitir una cotización informativa.');
            }
            $hoy = $this->fecha->hoy();
            $reserva = (int) ($data['reserva_dias'] ?? $dias);
            $vista = [
                'tipo_persona' => $persona->tipo_persona, 'nombre' => $persona->nombre ?: $dest['snapshot']['nombre_visible_pdf'],
                'producto' => $v->producto->nombre, 'moneda' => $v->moneda ?: 'MXN', 'version' => $v->numero, 'politica' => $p->numero,
                'fecha' => $hoy->toDateString(), 'oferta_dias' => (int) $data['oferta_dias'], 'reserva_dias' => $reserva, 'reserva_base' => $dias,
                'fin_oferta' => $hoy->copy()->addDays($data['oferta_dias'] - 1)->toDateString(),
                'fin_reserva' => $hoy->copy()->addDays($reserva - 1)->toDateString(),
                'fiscalidad' => $calc['resultado']['fiscalidad'],
                'tabla' => $calc['resultado']['tabla'], ...Arr::only($calc, ['condiciones', 'cat_visible', 'cat_leyenda', 'cat_etiqueta']),
                ...Arr::only($data, ['monto', 'periodicidad', 'plazo', 'metodo']),
            ];
            $snapshot = ['entrada' => Arr::except($data, 'huella'), 'vista' => $vista, 'persona_id' => $persona->id,
                'politica_id' => $p->id, 'politica_hash' => $p->snapshot_hash, 'financiera' => $fin, 'resultado' => $calc['resultado']];
            $hash = $this->finanzas->hash($snapshot);
            if (! $guardar) {
                return ['huella' => $hash, 'vista' => $vista];
            }
            if (! hash_equals($hash, $data['huella'])) {
                $this->error('Cambió la política, la fecha o el escenario. Revisa una nueva vista previa.');
            }
            $propuesta = Propuesta::create([...Arr::only($data, ['anterior_id', 'antecedente_id', 'clave_creacion']),
                'creada_por' => $actor->id, 'team_id' => $actual->current_team_id, 'sucursal_id' => $s, 'persona_id' => $persona->id,
                'nombre' => $vista['nombre'], 'producto_version_id' => $v->id, 'politica_id' => $p->id, 'snapshot' => $snapshot, 'snapshot_hash' => $hash]);
            if (! app(ActivityLogService::class)->log(ActivityEvent::ProposalPrepared, 'Propuesta de oferta preparada', $propuesta,
                isset($anterior) ? ['related' => ['type' => 'propuesta', 'id' => $anterior->id]] : [], $actor, sucursalId: $s)) {
                $this->error('No se pudo registrar la actividad de la propuesta.');
            }

            return $propuesta;
        }, attempts: 15);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['propuesta' => $mensaje]);
    }
}

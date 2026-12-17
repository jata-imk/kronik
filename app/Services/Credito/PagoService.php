<?php

namespace App\Services\Credito;

use App\Enums\ActivityEvent;
use App\Models\Credito;
use App\Models\CreditoPago;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\FechaEmpresa;
use App\Support\Decimal as D;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PagoService
{
    public function __construct(private MotorPagos $motor, private ImpuestoConceptoService $impuestos, private FechaEmpresa $fechaEmpresa, private LecturaCreditoService $lecturas) {}

    public function consultar(Credito $credito): array
    {
        try {
            $state = $this->estado($credito);

            return ['resumen' => $this->motor->resumen($this->motor->avanzar($state, $this->fechaEmpresa->hoy()->toDateString())), 'error' => null];
        } catch (ValidationException $e) {
            return ['resumen' => null, 'error' => collect($e->errors())->flatten()->implode(' ')];
        }
    }

    public function previa(Credito $credito, array $data, User $actor): array
    {
        $tipo = $data['operacion'] ?? 'pago';
        $this->autorizar($credito, $actor, match ($tipo) {
            'prepago' => 'prepay', 'liquidacion' => 'settle', default => 'pay'
        });
        $this->validarFecha($credito, $data['fecha_pago']);
        $antes = $this->estado($credito);
        $alDia = $this->motor->avanzar($antes, $data['fecha_pago']);
        if ($tipo !== 'pago') {
            $cronograma = $credito->cronogramas()->where('version', $antes['cronograma_version'] ?? 1)->firstOrFail();
            $this->verificar($cronograma->snapshot, $cronograma->snapshot_hash);
            $resultado = app(MotorAnticipos::class)->calcular($alDia, $cronograma->snapshot, $tipo,
                isset($data['importe']) ? (string) $data['importe'] : null, $data['comisiones_opcionales'] ?? []);
            $resultado['estado']['cronograma_version'] = (int) $credito->cronogramas()->max('version') + 1;
            $data['importe'] = $resultado['importe'];

            return [...array_intersect_key($resultado, array_flip(['importe', 'capital_anticipado', 'asignaciones', 'antes', 'despues', 'cronograma', 'evento', 'comparacion', 'proyeccion'])),
                'previa_hash' => $this->hash([$this->payload($credito, $data, $actor), $antes, $resultado]),
                'snapshot' => ['antes' => $antes, 'despues' => $resultado['estado'], 'asignaciones' => $resultado['asignaciones'], 'cronograma' => $resultado['cronograma']]];
        }
        $resultado = $this->motor->aplicar($alDia, (string) $data['importe']);
        if (D::compare($resultado['resumen']['capital_insoluto'], '0') === 0 && D::compare($resultado['resumen']['exigible'], '0') === 0) {
            foreach ($alDia['producto']['comisiones'] ?? [] as $comision) {
                if (in_array($comision['momento_cobro'], ['evento', 'liquidacion'], true)
                    && (! isset($comision['evento_cobro']) || $comision['evento_cobro'] === 'liquidacion_ordinaria')
                    && D::compare((string) $comision['importe'], '0') > 0) {
                    $this->error('El contrato contiene comisiones de cierre. Selecciona Liquidación para revisar su cotización completa.');
                }
            }
            $resultado['estado']['estado_operativo'] = 'liquidado';
            $resultado['resumen']['estado_operativo'] = 'liquidado';
        }
        foreach ($resultado['estado']['cargos'] as &$cargo) {
            if (($cargo['vigente'] ?? true) === false) {
                continue;
            }
            if ($cargo['tipo'] !== 'comision' || $cargo['fecha'] <= $data['fecha_pago']) {
                $cargo['contabilizado'] = D::round($cargo['generado']);
                $cargo['impuesto_contabilizado'] = $cargo['fiscalidad'] === null ? '0.00'
                    : $this->impuestos->calcular($cargo['fiscalidad'], $cargo['contabilizado'], $cargo['concepto'])['impuesto'];
            }
        }
        unset($cargo);
        $payload = $this->payload($credito, $data, $actor);

        return ['asignaciones' => $resultado['asignaciones'], 'antes' => $this->motor->resumen($alDia), 'despues' => $resultado['resumen'],
            'previa_hash' => $this->hash([$payload, $antes, $resultado]),
            'snapshot' => ['antes' => $antes, 'despues' => $resultado['estado'], 'asignaciones' => $resultado['asignaciones']]];
    }

    public function registrar(Credito $credito, array $data, User $actor): CreditoPago
    {
        try {
            return DB::transaction(function () use ($credito, $data, $actor) {
                $credito = Credito::lockForUpdate()->findOrFail($credito->id);
                $tipo = $data['operacion'] ?? 'pago';
                $this->autorizar($credito, $actor, match ($tipo) {
                    'prepago' => 'prepay', 'liquidacion' => 'settle', default => 'pay'
                });
                $payload = $this->payload($credito, $data, $actor);
                if ($existing = $this->reintento($data['idempotency_key'], $this->hash($payload))) {
                    return $existing;
                }
                $previa = $this->previa($credito, $data, $actor);
                if (! hash_equals($previa['previa_hash'], $data['previa_hash'])) {
                    $this->error('El crédito o la captura cambiaron. Vuelve a revisar la distribución antes de confirmar.');
                }
                $referenciaHash = hash('sha256', mb_strtoupper(trim($data['referencia']), 'UTF-8'));
                if (CreditoPago::where('referencia_hash', $referenciaHash)->exists()) {
                    $this->error('La referencia del pago ya está registrada. Revisa el recibo original; no cambies la referencia para duplicarlo.');
                }
                $pago = $credito->pagos()->create(['tipo' => $tipo, 'actor_id' => $actor->id, 'fecha_efectiva' => $data['fecha_pago'],
                    'importe' => D::round((string) $data['importe']), 'referencia' => trim($data['referencia']), 'referencia_hash' => $referenciaHash,
                    'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $this->hash($payload),
                    'snapshot' => $previa['snapshot'], 'snapshot_hash' => $this->hash($previa['snapshot'])]);
                $this->movimientos($credito, $pago, $previa['snapshot']);
                if (isset($previa['snapshot']['cronograma'])) {
                    $credito->cronogramas()->create(['version' => $previa['snapshot']['despues']['cronograma_version'],
                        'credito_pago_id' => $pago->id, 'fecha_efectiva' => $data['fecha_pago'], 'snapshot' => $previa['snapshot']['cronograma'],
                        'snapshot_hash' => $this->hash($previa['snapshot']['cronograma'])]);
                }
                app(ProyeccionCreditoService::class)->sincronizar($credito, $data['fecha_pago']);
                $communicationEvents = app(\App\Services\CommunicationEventService::class);
                $permiteAvisos = app(CapturaHistoricaService::class)->permiteAvisosFinancieros($credito);
                if ($permiteAvisos) {
                    $communicationEvents->paymentRecorded($credito, $pago);
                }
                if (($previa['snapshot']['despues']['estado_operativo'] ?? null) === 'liquidado' && $permiteAvisos) {
                    $communicationEvents->creditSettled($credito, $pago);
                }
                $communicationEvents->reconcileCreditReminders($credito);
                app(ActivityLogService::class)->log(ActivityEvent::CreditPaymentRecorded, 'Pago manual QA registrado', $credito,
                    ['related' => ['type' => 'credito_pago', 'id' => $pago->id]], $actor, sucursalId: $credito->sucursal_id);

                return $pago;
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $e) {
            $this->error('Otra operación ya registró este pago o referencia. Actualiza la página y revisa el historial.');
        }
    }

    public function reversar(Credito $credito, CreditoPago $pago, array $data, User $actor): CreditoPago
    {
        try {
            return DB::transaction(function () use ($credito, $pago, $data, $actor) {
                $credito = Credito::lockForUpdate()->findOrFail($credito->id);
                $this->autorizar($credito, $actor, 'reversePayment');
                abort_unless($pago->credito_id === $credito->id, 404);
                $hash = $this->hash(['tipo' => 'reverso', 'credito' => $credito->id, 'pago' => $pago->id, 'actor' => $actor->id, 'motivo' => $data['motivo']]);
                if ($existing = $this->reintento($data['idempotency_key'], $hash)) {
                    return $existing;
                }
                if (! in_array($pago->tipo, ['pago', 'prepago', 'liquidacion'], true) || $pago->reverso()->exists() || $credito->pagos()->latest('id')->value('id') !== $pago->id
                    || $credito->movimientos()->whereDate('fecha_efectiva', '>', $pago->fecha_efectiva->toDateString())->exists()) {
                    $this->error('En esta versión solo puedes revertir el último pago, sin movimientos posteriores. No se borra ni recalcula historia posterior.');
                }
                $this->estado($credito);
                $this->verificar($pago->snapshot, $pago->snapshot_hash);
                $snapshot = ['antes' => $pago->snapshot['despues'], 'despues' => $pago->snapshot['antes'], 'asignaciones' => $pago->snapshot['asignaciones']];
                if (isset($pago->snapshot['cronograma'])) {
                    $anterior = $credito->cronogramas()->where('version', $snapshot['despues']['cronograma_version'] ?? 1)->firstOrFail();
                    $this->verificar($anterior->snapshot, $anterior->snapshot_hash);
                    $snapshot['cronograma'] = $anterior->snapshot;
                    $snapshot['despues']['cronograma_version'] = (int) $credito->cronogramas()->max('version') + 1;
                }
                $fechaEfectiva = $pago->fecha_efectiva->toDateString();
                $reverso = $credito->pagos()->create(['tipo' => 'reverso', 'reversa_de' => $pago->id, 'actor_id' => $actor->id,
                    'fecha_efectiva' => $fechaEfectiva, 'importe' => $pago->importe, 'motivo' => $data['motivo'],
                    'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash, 'snapshot' => $snapshot, 'snapshot_hash' => $this->hash($snapshot)]);
                if (isset($snapshot['cronograma'])) {
                    $credito->cronogramas()->create(['version' => $snapshot['despues']['cronograma_version'], 'credito_pago_id' => $reverso->id,
                        'fecha_efectiva' => $fechaEfectiva, 'snapshot' => $snapshot['cronograma'], 'snapshot_hash' => $this->hash($snapshot['cronograma'])]);
                }
                foreach ($credito->movimientos()->where('credito_pago_id', $pago->id)->get() as $movimiento) {
                    $credito->movimientos()->create(['credito_pago_id' => $reverso->id, 'actor_id' => $actor->id, 'tipo' => 'reverso',
                        'concepto' => $movimiento->concepto, 'fecha_efectiva' => $fechaEfectiva, 'importe' => D::sub('0', $movimiento->importe, 2)]);
                }
                app(ProyeccionCreditoService::class)->sincronizar($credito, $fechaEfectiva);
                app(\App\Services\CommunicationEventService::class)->paymentReversed($credito, $pago);
                app(ActivityLogService::class)->log(ActivityEvent::CreditPaymentReversed, 'Pago QA revertido por compensación', $credito,
                    ['related' => ['type' => 'credito_pago', 'id' => $reverso->id]], $actor, sucursalId: $credito->sucursal_id);

                return $reverso;
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $e) {
            $this->error('Otra operación ya registró esta corrección. Actualiza la página y revisa el historial antes de continuar.');
        }
    }

    private function estado(Credito $credito): array
    {
        $estado = $this->lecturas->estado($credito)->estado;
        if ($estado === null) {
            $this->error('Este crédito no conserva una política de atraso explícita. No se pueden asignar reglas nuevas al contrato histórico.');
        }

        return $estado;
    }

    private function autorizar(Credito $credito, User $actor, string $accion): void
    {
        Gate::forUser($actor)->authorize($accion, $credito);
        // Super Admin bypasses policies, but not these operational invariants.
        if (! $actor->currentSucursal?->activa || (int) $actor->current_sucursal_id !== (int) $credito->sucursal_id) {
            $this->error('Selecciona la sucursal activa responsable del crédito.');
        }
        if ($credito->modo !== 'qa' || app()->isProduction() || config('originacion.qa_habilitado') !== true) {
            $this->error('Los pagos, anticipos y liquidaciones manuales QA solo están disponibles en entornos de desarrollo o QA. No autorizan dinero real.');
        }
    }

    private function validarFecha(Credito $credito, string $fecha): void
    {
        if ($fecha < $credito->fecha_desembolso->toDateString() || $fecha > $this->fechaEmpresa->hoy()->toDateString()) {
            $this->error('La fecha debe estar entre el desembolso y hoy, en la zona horaria de la institución. No se admiten pagos futuros.');
        }
        if ($credito->movimientos()->whereDate('fecha_efectiva', '>', $fecha)->exists()) {
            $this->error('No puedes registrar este pago con esa fecha porque el crédito tiene movimientos posteriores.');
        }
    }

    private function payload(Credito $credito, array $data, User $actor): array
    {
        $tipo = $data['operacion'] ?? 'pago';
        $payload = ['tipo' => $tipo, 'credito' => $credito->id, 'actor' => $actor->id, 'fecha' => $data['fecha_pago'],
            'importe' => D::round((string) $data['importe']), 'referencia' => trim($data['referencia'])];
        if ($tipo !== 'pago') {
            $payload['opcionales'] = $data['comisiones_opcionales'] ?? [];
        }

        return $payload;
    }

    private function reintento(string $key, string $hash): ?CreditoPago
    {
        $existing = CreditoPago::where('idempotency_key', $key)->first();
        if ($existing && ! hash_equals($existing->payload_hash, $hash)) {
            $this->error('Este envío ya fue utilizado con otros datos. Revisa el registro original.');
        }

        return $existing;
    }

    private function movimientos(Credito $credito, CreditoPago $pago, array $snapshot): void
    {
        foreach ($snapshot['despues']['cargos'] as $key => $cargo) {
            $anterior = $snapshot['antes']['cargos'][$key] ?? ['contabilizado' => '0.00', 'impuesto_contabilizado' => '0.00', 'pagado' => '0.00', 'impuesto_pagado' => '0.00'];
            foreach (['devengo' => $cargo['tipo'] === 'capital' ? '0.00' : D::sub($cargo['contabilizado'], $anterior['contabilizado'], 2), 'impuesto' => D::sub($cargo['impuesto_contabilizado'], $anterior['impuesto_contabilizado'], 2),
                'pago_concepto' => D::sub($anterior['pagado'], $cargo['pagado'], 2), 'pago_impuesto' => D::sub($anterior['impuesto_pagado'], $cargo['impuesto_pagado'], 2)] as $tipo => $importe) {
                if (D::compare($importe, '0') !== 0) {
                    $credito->movimientos()->create(['credito_pago_id' => $pago->id, 'actor_id' => $pago->actor_id, 'tipo' => $tipo,
                        'concepto' => $key, 'fecha_efectiva' => $pago->fecha_efectiva, 'importe' => $importe]);
                }
            }
        }
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function verificar(array $data, string $hash): void
    {
        if (! hash_equals($hash, $this->hash($data))) {
            $this->error('La evidencia del crédito cambió. Solicita revisión al administrador antes de registrar pagos.');
        }
    }

    private function error(string $message): never
    {
        throw ValidationException::withMessages(['pago' => $message]);
    }
}

<?php

namespace App\Services\Communications;

use App\Enums\ActivityEvent;
use App\Models\CommunicationChannel;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Cache\NullStore;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Isolated manual SMS test mode (simulated and real) completely separate from automated rules and traffic barriers.
 */
final class SmsTestService
{
    public const TEST_MESSAGE = 'Kronik: mensaje de prueba SMS. No contiene datos de clientes.';

    public const MAX_SEGMENTS = 2;

    public function __construct(
        private LabsMobileConfiguration $configuration,
        private LabsMobileSmsTransport $transport,
        private LabsMobileRequestLimiter $limiter,
        private SmsText $text,
        private ActivityLogService $activity,
        private CommunicationTestPreviewService $previewService,
    ) {}

    /**
     * Read-only state for the Pruebas tab. Never performs HTTP, DB writes, or exposes full phones/secrets.
     */
    public function stateForTeam(int $teamId, bool $canTest): array
    {
        $channel = CommunicationChannel::where('team_id', $teamId)->where('channel', 'sms')->first();
        $legacy = $channel !== null && ($channel->provider !== 'labsmobile' || $channel->getRawOriginal('secret') !== null);
        $measure = $this->text->measure(self::TEST_MESSAGE, true);

        $simulateBlockers = [];
        if ($legacy) {
            $simulateBlockers[] = 'Hay una configuración SMS anterior que debe retirarse antes de continuar.';
        } elseif ($channel === null) {
            $simulateBlockers[] = 'Primero guarda el canal SMS en la pestaña Canales.';
        }

        $realModeEnabled = $this->configuration->testModeEnabled();
        $recipients = $this->configuration->authorizedTestRecipients();
        $presence = $this->configuration->presence();
        $windowMinutes = $this->windowMinutes();
        $realMaxAttempts = $this->maxAttempts('real');
        $realUsage = $this->inspectUsage($teamId, 'real');
        $realAttemptsUsed = $realUsage['available'] ? $realUsage['used'] : $realMaxAttempts;
        $realAttemptsRemaining = $realUsage['available'] ? max(0, $realMaxAttempts - $realAttemptsUsed) : 0;

        $realBlockers = [];
        $channelSetupRequired = false;

        if ($legacy) {
            $realBlockers[] = 'Hay una configuración SMS anterior que debe retirarse antes de continuar.';
        } elseif ($channel === null) {
            $realBlockers[] = 'Primero guarda el canal SMS en la pestaña Canales.';
            $channelSetupRequired = true;
        } elseif ($channel->eligibility === 'rejected') {
            $realBlockers[] = 'El uso del canal SMS está rechazado; no se permiten envíos de prueba reales.';
        } elseif (! in_array($channel->eligibility, ['testing', 'approved'], true)) {
            $realBlockers[] = 'Marca el canal SMS como «En preparación para pruebas» o «Aprobado» en la pestaña Canales antes de enviar un SMS real.';
            $channelSetupRequired = true;
        }

        if (! $presence['credentials']) {
            $realBlockers[] = 'Falta conectar el servicio de mensajes SMS.';
        }
        if (! $presence['sender']) {
            $realBlockers[] = 'Falta configurar un remitente válido para los mensajes SMS.';
        }
        if (! $realModeEnabled) {
            $realBlockers[] = 'Las pruebas reales de SMS están desactivadas en el sistema.';
        }
        if ($recipients === []) {
            $realBlockers[] = 'Falta registrar al menos un teléfono autorizado para pruebas SMS.';
        }
        if (! $realUsage['available']) {
            $realBlockers[] = 'El control compartido de intentos de prueba SMS no está disponible en este momento.';
        } elseif ($realAttemptsRemaining === 0) {
            $realBlockers[] = sprintf(
                'Se alcanzó el límite de %d intentos reales en %d minutos. Espera unos minutos antes de volver a intentar.',
                $realMaxAttempts,
                $windowMinutes,
            );
        }

        return [
            'message' => self::TEST_MESSAGE,
            'encoding' => $measure['encoding'],
            'units' => $measure['units'],
            'segments' => $measure['segments'],
            'max_segments' => self::MAX_SEGMENTS,
            'real_mode_enabled' => $realModeEnabled,
            'can_simulate' => $simulateBlockers === [],
            'simulate_blockers' => $simulateBlockers,
            'can_send_real' => $realBlockers === [],
            'real_blockers' => $realBlockers,
            'channel_setup_required' => $channelSetupRequired,
            'real_max_attempts' => $realMaxAttempts,
            'real_attempts_used' => $realAttemptsUsed,
            'real_attempts_remaining' => $realAttemptsRemaining,
            'window_minutes' => $windowMinutes,
            'authorized_recipients' => $canTest
                ? array_map(fn (array $item) => [
                    'key' => $item['key'],
                    'label' => $item['mask'],
                    'last4' => $item['last4'],
                ], $recipients)
                : [],
        ];
    }

    /**
     * Execute a simulated (zero HTTP) or real (whitelisted LabsMobile HTTP) SMS test.
     *
     * @return array{mode: string, status: string, correlation_id: string, recipient_mask: ?string, recipient_last4: ?string, segments: int, source: string, template_name: ?string, tested_at: string, team_id: int}
     */
    public function execute(User $actor, string $mode, ?string $recipientKey = null, ?int $templateId = null, string $renderMode = 'sample'): array
    {
        $teamId = $actor->current_team_id;
        $channel = CommunicationChannel::where('team_id', $teamId)->where('channel', 'sms')->first();

        if ($channel === null) {
            throw ValidationException::withMessages([
                'channel' => 'Primero guarda el canal SMS en la pestaña Canales.',
            ]);
        }

        if ($channel->provider !== 'labsmobile' || $channel->getRawOriginal('secret') !== null) {
            throw ValidationException::withMessages([
                'channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.',
            ]);
        }

        $resolved = $this->previewService->resolveForSms($templateId, $renderMode);
        $measure = $resolved['measurement'];
        if ($measure['exceeds_limit']) {
            throw ValidationException::withMessages([
                $templateId !== null ? 'notification_template_id' : 'mode' => $templateId !== null
                    ? 'La plantilla seleccionada supera el máximo permitido de dos segmentos SMS.'
                    : 'El mensaje de prueba supera el máximo permitido de dos segmentos.',
            ]);
        }

        $recipient = null;
        if ($recipientKey !== null && $recipientKey !== '') {
            $recipient = $this->configuration->findAuthorizedTestRecipient($recipientKey);
            if ($recipient === null) {
                throw ValidationException::withMessages([
                    'recipient_key' => 'El teléfono seleccionado no está autorizado para pruebas SMS.',
                ]);
            }
        }

        if ($mode === 'simulated') {
            return $this->executeSimulated($actor, $channel, $recipient, $resolved);
        }

        return $this->executeReal($actor, $channel, $recipient, $resolved);
    }

    private function executeSimulated(User $actor, CommunicationChannel $channel, ?array $recipient, array $resolved): array
    {
        $measure = $resolved['measurement'];
        $cache = $this->quotaCache('simulated');
        if ($cache === null) {
            $this->auditRateLimited($actor, $channel, 'simulated');

            throw ValidationException::withMessages([
                'mode' => 'El control de intentos de prueba SMS no está disponible en este momento.',
            ]);
        }
        $key = $this->quotaKey($channel->team_id, 'simulated');
        $max = $this->maxAttempts('simulated');
        $windowSeconds = $this->windowMinutes() * 60;
        $correlationId = bin2hex(random_bytes(10));
        $auditFailed = false;

        try {
            $result = $cache->lock($key.':lock', 15)->get(function () use ($cache, $key, $max, $windowSeconds, $actor, $channel, $correlationId, $resolved, &$auditFailed) {
                $now = now()->timestamp;
                $timestamps = $this->pruneTimestamps($cache->get($key, []), $now - $windowSeconds);
                if (count($timestamps) >= $max) {
                    return ['outcome' => 'quota_exceeded', 'retry_after' => $this->retryAfterMinutes($timestamps, $now, $windowSeconds)];
                }

                try {
                    DB::transaction(function () use ($actor, $channel, $correlationId, $resolved): void {
                        $metadata = [
                            'state' => $resolved['source'] === 'template' ? 'simulated_template' : 'simulated',
                            'provider' => 'labsmobile',
                            'result' => 'simulated',
                            'related' => ['type' => 'sms_test', 'id' => $correlationId],
                        ];
                        $this->activity->log(
                            ActivityEvent::CommunicationSmsTestExecuted,
                            'Prueba SMS simulada ejecutada',
                            $channel,
                            $metadata,
                            causer: $actor,
                            teamId: $channel->team_id,
                            sucursalId: $actor->current_sucursal_id,
                            inheritActorContext: false,
                        );
                    });
                } catch (Throwable $exception) {
                    $auditFailed = true;
                    throw $exception;
                }

                $timestamps[] = $now;
                $cache->put($key, $timestamps, $windowSeconds + 60);

                return ['outcome' => 'simulated'];
            });
        } catch (Throwable $exception) {
            if ($auditFailed) {
                throw $exception;
            }
            $this->auditRateLimited($actor, $channel, 'simulated');

            throw ValidationException::withMessages([
                'mode' => 'El control de intentos de prueba SMS no está disponible en este momento.',
            ]);
        }

        if (! is_array($result)) {
            $this->auditRateLimited($actor, $channel, 'simulated');

            throw ValidationException::withMessages([
                'mode' => 'Hay otra simulación SMS en curso. Espera unos segundos antes de intentar de nuevo.',
            ]);
        }

        if ($result['outcome'] === 'quota_exceeded') {
            $this->auditRateLimited($actor, $channel, 'simulated');

            throw ValidationException::withMessages([
                'mode' => sprintf(
                    'Se alcanzó el límite temporal de simulaciones SMS. Intenta de nuevo en aproximadamente %d min.',
                    $result['retry_after'],
                ),
            ]);
        }

        return [
            'mode' => 'simulated',
            'status' => 'simulated',
            'correlation_id' => $correlationId,
            'recipient_mask' => $recipient['mask'] ?? null,
            'recipient_last4' => $recipient['last4'] ?? null,
            'segments' => $measure['segments'],
            'source' => $resolved['source'],
            'template_name' => $resolved['template_name'],
            'tested_at' => now()->toIso8601String(),
            'team_id' => $channel->team_id,
        ];
    }

    private function executeReal(User $actor, CommunicationChannel $channel, ?array $recipient, array $resolved): array
    {
        $measure = $resolved['measurement'];
        if ($channel->eligibility === 'rejected') {
            throw ValidationException::withMessages([
                'channel' => 'El uso del canal SMS está rechazado; no se permiten envíos de prueba reales.',
            ]);
        }

        if (! in_array($channel->eligibility, ['testing', 'approved'], true)) {
            throw ValidationException::withMessages([
                'channel' => 'Marca el canal SMS como «En preparación para pruebas» o «Aprobado» en la pestaña Canales antes de enviar un SMS real.',
            ]);
        }

        if (! $this->configuration->credentialsConfigured()) {
            throw ValidationException::withMessages([
                'channel' => 'Falta conectar el servicio de mensajes SMS antes de enviar una prueba real.',
            ]);
        }

        if (! $this->configuration->senderConfigured()) {
            throw ValidationException::withMessages([
                'channel' => 'Falta configurar un remitente válido para los mensajes SMS.',
            ]);
        }

        if (! $this->configuration->testModeEnabled()) {
            throw ValidationException::withMessages([
                'mode' => 'Las pruebas reales de SMS están desactivadas en el sistema.',
            ]);
        }

        if ($this->configuration->authorizedTestRecipients() === []) {
            throw ValidationException::withMessages([
                'recipient_key' => 'Falta registrar al menos un teléfono autorizado para pruebas SMS.',
            ]);
        }

        if ($recipient === null) {
            throw ValidationException::withMessages([
                'recipient_key' => 'Selecciona un teléfono autorizado para enviar el SMS de prueba.',
            ]);
        }

        $cache = $this->quotaCache('real');
        if ($cache === null) {
            $this->auditRateLimited($actor, $channel, 'real');

            throw ValidationException::withMessages([
                'mode' => 'El control compartido de intentos de prueba SMS no está disponible en este momento.',
            ]);
        }

        $max = $this->maxAttempts('real');
        $windowSeconds = $this->windowMinutes() * 60;
        $precheck = $this->inspectUsage($channel->team_id, 'real');
        if (! $precheck['available']) {
            $this->auditRateLimited($actor, $channel, 'real');

            throw ValidationException::withMessages([
                'mode' => 'El control compartido de intentos de prueba SMS no está disponible en este momento.',
            ]);
        }
        if ($precheck['used'] >= $max) {
            $this->auditRateLimited($actor, $channel, 'real');

            throw ValidationException::withMessages([
                'mode' => sprintf(
                    'Se alcanzó el límite de %d intentos reales en %d minutos. Intenta de nuevo en aproximadamente %d min.',
                    $max,
                    $this->windowMinutes(),
                    $precheck['retry_after'],
                ),
            ]);
        }

        $key = $this->quotaKey($channel->team_id, 'real');
        $outcome = $this->limiter->run(function () use ($cache, $key, $max, $windowSeconds, $recipient, $resolved) {
            $reserved = $cache->lock($key.':lock', 15)->get(function () use ($cache, $key, $max, $windowSeconds) {
                $now = now()->timestamp;
                $timestamps = $this->pruneTimestamps($cache->get($key, []), $now - $windowSeconds);
                if (count($timestamps) >= $max) {
                    return ['allowed' => false, 'retry_after' => $this->retryAfterMinutes($timestamps, $now, $windowSeconds)];
                }
                $timestamps[] = $now;
                if (! $cache->put($key, $timestamps, $windowSeconds + 60)) {
                    return null;
                }

                return ['allowed' => true];
            });

            if (! is_array($reserved)) {
                return ['outcome' => 'limiter_busy'];
            }
            if (! $reserved['allowed']) {
                return ['outcome' => 'quota_exceeded', 'retry_after' => $reserved['retry_after']];
            }

            $correlationId = bin2hex(random_bytes(10));
            $receipt = $this->transport->sendTest($recipient['e164'], $resolved['body'], $correlationId);

            return [
                'outcome' => 'sent',
                'status' => $receipt['status'],
                'correlation_id' => $correlationId,
            ];
        });

        if (! is_array($outcome) || $outcome['outcome'] === 'limiter_busy') {
            $this->auditRateLimited($actor, $channel, 'real');

            throw ValidationException::withMessages([
                'mode' => 'Hay otra comprobación o envío SMS en curso. Espera unos segundos antes de intentar de nuevo.',
            ]);
        }

        if ($outcome['outcome'] === 'quota_exceeded') {
            $this->auditRateLimited($actor, $channel, 'real');

            throw ValidationException::withMessages([
                'mode' => sprintf(
                    'Se alcanzó el límite de %d intentos reales en %d minutos. Intenta de nuevo en aproximadamente %d min.',
                    $max,
                    $this->windowMinutes(),
                    $outcome['retry_after'],
                ),
            ]);
        }

        $metadata = [
            'state' => $resolved['source'] === 'template' ? 'real_template' : 'real',
            'provider' => 'labsmobile',
            'result' => $outcome['status'],
            'related' => ['type' => 'sms_test', 'id' => $outcome['correlation_id']],
        ];

        $this->activity->log(
            ActivityEvent::CommunicationSmsTestExecuted,
            'Prueba SMS real ejecutada',
            $channel,
            $metadata,
            causer: $actor,
            teamId: $channel->team_id,
            sucursalId: $actor->current_sucursal_id,
            inheritActorContext: false,
        );

        return [
            'mode' => 'real',
            'status' => $outcome['status'],
            'correlation_id' => $outcome['correlation_id'],
            'recipient_mask' => $recipient['mask'],
            'recipient_last4' => $recipient['last4'],
            'segments' => $measure['segments'],
            'source' => $resolved['source'],
            'template_name' => $resolved['template_name'],
            'tested_at' => now()->toIso8601String(),
            'team_id' => $channel->team_id,
        ];
    }

    private function auditRateLimited(User $actor, CommunicationChannel $channel, string $mode): void
    {
        $this->activity->log(
            ActivityEvent::CommunicationSmsTestExecuted,
            'Prueba SMS bloqueada por límite de intentos',
            $channel,
            [
                'state' => $mode,
                'provider' => 'labsmobile',
                'result' => 'rate_limited',
            ],
            causer: $actor,
            teamId: $channel->team_id,
            sucursalId: $actor->current_sucursal_id,
            inheritActorContext: false,
        );
    }

    /**
     * @return array{available: bool, used: int, retry_after: int}
     */
    private function inspectUsage(int $teamId, string $mode): array
    {
        $cache = $this->quotaCache($mode);
        if ($cache === null) {
            return ['available' => false, 'used' => 0, 'retry_after' => 1];
        }

        try {
            $windowSeconds = $this->windowMinutes() * 60;
            $now = now()->timestamp;
            $timestamps = $this->pruneTimestamps($cache->get($this->quotaKey($teamId, $mode), []), $now - $windowSeconds);

            return [
                'available' => true,
                'used' => count($timestamps),
                'retry_after' => $this->retryAfterMinutes($timestamps, $now, $windowSeconds),
            ];
        } catch (Throwable) {
            return ['available' => false, 'used' => 0, 'retry_after' => 1];
        }
    }

    private function quotaCache(string $mode): ?CacheRepository
    {
        $store = (string) config('comunicaciones.sms.rate_cache_store', 'database');
        if ($store === 'array' && ! app()->environment('testing')) {
            if ($mode === 'real') {
                return null;
            }
            $store = (string) config('cache.default', 'database');
        }

        try {
            $repository = Cache::store($store);
            $driver = $repository->getStore();

            return $driver instanceof LockProvider && ! $driver instanceof NullStore ? $repository : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function quotaKey(int $teamId, string $mode): string
    {
        return "sms_test_quota:{$teamId}:{$mode}";
    }

    private function maxAttempts(string $mode): int
    {
        $realMax = min(20, max(1, (int) config('comunicaciones.sms_test.max_attempts', 5)));

        return $mode === 'real' ? $realMax : max(20, $realMax * 4);
    }

    private function windowMinutes(): int
    {
        return min(1440, max(5, (int) config('comunicaciones.sms_test.window_minutes', 60)));
    }

    /**
     * @return array<int, int>
     */
    private function pruneTimestamps(mixed $raw, int $cutoff): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($value) => is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0), $raw),
            static fn (int $timestamp) => $timestamp > $cutoff,
        ));
    }

    /**
     * @param  array<int, int>  $timestamps
     */
    private function retryAfterMinutes(array $timestamps, int $now, int $windowSeconds): int
    {
        if ($timestamps === []) {
            return 1;
        }
        $oldest = min($timestamps);
        $remainingSeconds = max(1, ($oldest + $windowSeconds) - $now);

        return max(1, (int) ceil($remainingSeconds / 60));
    }
}

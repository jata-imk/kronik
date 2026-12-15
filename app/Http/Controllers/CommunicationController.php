<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Http\Requests\Communications\ConfigureChannelRequest;
use App\Http\Requests\Communications\ConfigureRuleRequest;
use App\Http\Requests\Communications\GrantConsentRequest;
use App\Http\Requests\Communications\SendSmsTestRequest;
use App\Http\Requests\Communications\SendWhatsAppTestRequest;
use App\Mail\CommunicationMail;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationConsent;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Services\ActivityLogService;
use App\Services\Communications\CommunicationChannelService;
use App\Services\Communications\CommunicationOrchestrator;
use App\Services\Communications\EmailConfiguration;
use App\Services\Communications\EmailTransport;
use App\Services\Communications\LabsMobileConfiguration;
use App\Services\Communications\LabsMobileSmsTransport;
use App\Services\Communications\MetaWhatsAppTransport;
use App\Services\Communications\SmsTestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CommunicationController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('read comunicaciones');
        $teamId = $request->user()->current_team_id;
        abort_unless($teamId, 403);
        $filters = $request->validate([
            'channel' => ['nullable', 'in:email,sms,whatsapp'],
            'event_type' => ['nullable', 'in:payment_received,upcoming_due'],
            'status' => ['nullable', 'in:prepared,queued,sending,accepted,delivered,read,failed,cancelled,uncertain'],
            'cliente_id' => ['nullable', 'integer', 'min:1'],
            'credito_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $versionSummary = fn ($query) => $query->select('notification_template_versions.id', 'notification_template_versions.notification_template_id', 'notification_template_versions.number', 'notification_template_versions.state');
        $history = CommunicationDelivery::with('notificationVersion:id,notification_template_id,number,state')->where('team_id', $teamId)
            ->whereHas('event', fn ($query) => $query->where('sucursal_id', $request->user()->current_sucursal_id)
                ->when($filters['event_type'] ?? null, fn ($query, $event) => $query->where('event_type', $event)))
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['cliente_id'] ?? null, fn ($query, $client) => $query->where('cliente_id', $client))
            ->when($filters['credito_id'] ?? null, fn ($query, $credit) => $query->where('credito_id', $credit))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->with('event:id,event_type,sucursal_id')->latest();

        return Inertia::render('Communications/Index', [
            'dataContext' => ['team_id' => $teamId, 'sucursal_id' => $request->user()->current_sucursal_id],
            'consentClient' => app(\App\Services\Communications\ConsentClientLookupService::class)->selected($request->user(), $filters['cliente_id'] ?? null),
            'channelStates' => app(\App\Services\Communications\CommunicationChannelStatusService::class)->forTeam($teamId),
            'noticeSeverity' => $request->session()->get('communication_notice_severity', 'success'),
            'channels' => CommunicationChannel::where('team_id', $teamId)->get()
                ->map(function ($item) {
                    $fields = ['id', 'channel', 'provider', 'enabled', 'eligibility', 'eligibility_reference', 'checked_at'];
                    if ($item->channel === 'whatsapp') {
                        $fields[] = 'sender';
                    }
                    if ($item->channel === 'email') {
                        $fields[] = 'from_name';
                        $fields[] = 'reply_to';
                    }

                    return $item->only($fields) + ['has_secret' => $item->channel === 'sms'
                        ? app(LabsMobileConfiguration::class)->credentialsConfigured() : filled($item->secret)];
                }),
            'emailConfiguration' => Inertia::always(fn () => app(EmailConfiguration::class)->presence()),
            'smsConfiguration' => app(LabsMobileConfiguration::class)->presence(),
            'capabilities' => ['email' => app(EmailTransport::class)->capabilities(),
                'sms' => app(LabsMobileSmsTransport::class)->capabilities(),
                'whatsapp' => app(MetaWhatsAppTransport::class)->capabilities()],
            'canReadNotifications' => Inertia::always(fn () => $request->user()->can('read plantillas-notificaciones')),
            'notificationTemplates' => \App\Models\NotificationTemplate::whereHas('activeVersion')->with(['activeVersion' => $versionSummary])->orderBy('name')->get(['id', 'name', 'channel', 'event_type']),
            'rules' => CommunicationRule::with(['notificationTemplate:id,name,channel,event_type', 'notificationTemplate.activeVersion' => $versionSummary])->where('team_id', $teamId)->orderBy('event_type')->get(),
            'ruleDefaults' => [
                'leadDays' => config('comunicaciones.default_lead_days'),
                'maxLeadDays' => config('comunicaciones.max_lead_days'),
                'timezone' => config('comunicaciones.default_timezone'),
                'windowStart' => config('comunicaciones.default_window_start'),
                'windowEnd' => config('comunicaciones.default_window_end'),
                'dailyLimit' => config('comunicaciones.default_daily_limit'),
                'maxDailyLimit' => config('comunicaciones.max_daily_limit'),
            ],
            'consents' => CommunicationConsent::with('cliente:id,sucursal_id,email,telefono_codigo_pais,telefono')->where('team_id', $teamId)->whereHas('cliente',
                fn ($query) => $query->where('sucursal_id', $request->user()->current_sucursal_id))
                ->when($filters['cliente_id'] ?? null, fn ($query, $client) => $query->where('cliente_id', $client))
                ->latest()->limit(30)->get()->map(fn ($item) => $item->only(['id', 'cliente_id', 'channel', 'purpose', 'source', 'granted_at', 'revoked_at'])
                    + ['effective_status' => app(CommunicationOrchestrator::class)->consentStatus($item),
                        'can_revoke' => $request->user()->can('manage comunicaciones') && Gate::forUser($request->user())->allows('update', $item->cliente)]),
            'deliveries' => $history->paginate(20)->withQueryString()->through(fn ($item) => $item->only(['id', 'communication_event_id',
                'cliente_id', 'credito_id', 'channel', 'status', 'reason', 'attempted_at', 'accepted_at', 'delivered_at',
                'read_at', 'queued_at', 'created_at', 'provider_message_id', 'provider', 'provider_correlation_id', 'template_version', 'notification_template_version_id']) + ['notification_version' => $item->notificationVersion, 'event_type' => $item->event?->event_type]),
            'filters' => $filters,
            'activeTab' => in_array($request->query('tab'), ['channels', 'rules', 'consents', 'history', 'tests'], true)
                ? $request->query('tab') : 'channels',
            'notice' => $request->session()->get('success'),
            'canManage' => Inertia::always(fn () => $request->user()->can('manage comunicaciones')),
            'canGrantConsent' => Inertia::always(fn () => $request->user()->can('manage comunicaciones') && $request->user()->can('update clientes')),
            'canTest' => Inertia::always(fn () => $request->user()->can('send test comunicaciones')),
            'sendingEnabled' => config('comunicaciones.send_enabled') === true,
            'controlledTestsEnabled' => ! app()->isProduction() && config('comunicaciones.controlled_tests_enabled') === true,
            'testRecipient' => Inertia::always(fn () => $request->user()->can('send test comunicaciones') && ! app()->isProduction() && config('comunicaciones.controlled_tests_enabled') === true ? config('comunicaciones.test_recipient') : null),
            'whatsappTestEnabled' => Inertia::always(fn () => config('comunicaciones.whatsapp_test_enabled') === true
                && filled(config('comunicaciones.whatsapp_test_recipient'))),
            'whatsappTestMessageId' => Inertia::always(fn () => $request->user()->can('send test comunicaciones')
                ? $request->session()->get('whatsappTestMessageId') : null),
            'smsTest' => Inertia::always(fn () => app(SmsTestService::class)->stateForTeam($teamId, $request->user()->can('send test comunicaciones'))),
            'smsTestResult' => function () use ($request, $teamId) {
                if (! $request->user()->can('send test comunicaciones')) {
                    return null;
                }
                $result = $request->session()->get('communication_sms_test_result');

                return is_array($result) && ($result['team_id'] ?? null) === $teamId ? $result : null;
            },
        ]);
    }

    public function configureChannel(ConfigureChannelRequest $request, CommunicationChannelService $service)
    {
        $service->configure($request->validated(), $request->user());

        return back()->with('success', 'Canal actualizado.');
    }

    public function setChannelEnabled(ConfigureChannelRequest $request, CommunicationChannelService $service)
    {
        $service->setEnabled($request->validated('channel'), $request->boolean('enabled'), $request->user());

        return back()->with('success', 'Canal actualizado.');
    }

    public function consentClients(\App\Http\Requests\Communications\SearchConsentClientRequest $request, \App\Services\Communications\ConsentClientLookupService $service)
    {
        return response()->json($service->search($request->user(), $request->validated('buscar') ?? ''), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function configureRule(ConfigureRuleRequest $request, \App\Services\Communications\CommunicationRuleService $service)
    {
        $service->save($request->validated(), $request->user());

        return back()->with('success', 'Regla y plantilla actualizadas.');
    }

    public function setRuleEnabled(ConfigureRuleRequest $request, \App\Services\Communications\CommunicationRuleService $service)
    {
        $service->setEnabled($request->validated('event_type'), $request->validated('channel'), $request->boolean('enabled'), $request->user());

        return back()->with('success', 'Estado de la regla actualizado.');
    }

    public function grantConsent(GrantConsentRequest $request, Cliente $cliente, CommunicationOrchestrator $service)
    {
        $service->grantConsent($cliente, $request->user()->current_team_id, $request->validated(), $request->user());

        return back()->with('success', 'Consentimiento registrado.');
    }

    public function revokeConsent(Request $request, Cliente $cliente, CommunicationConsent $consent, CommunicationOrchestrator $service)
    {
        Gate::authorize('manage comunicaciones');
        Gate::authorize('update', $cliente);
        abort_unless($consent->cliente_id === $cliente->id && $consent->team_id === $request->user()->current_team_id, 404);
        $service->revokeConsent($consent, $request->user());

        return back()->with('success', 'Consentimiento revocado.');
    }

    public function sendTest(Request $request, ActivityLogService $activity)
    {
        Gate::authorize('send test comunicaciones');
        $data = $request->validate(['channel' => ['required', 'in:email'], 'recipient' => ['required', 'email']]);
        if (app()->isProduction() || config('comunicaciones.controlled_tests_enabled') !== true) {
            throw ValidationException::withMessages(['recipient' => 'Las pruebas de correo están desactivadas en el sistema.']);
        }
        $emailConfig = app(EmailConfiguration::class);
        if (! config('comunicaciones.test_recipient')
            || ! hash_equals(mb_strtolower(config('comunicaciones.test_recipient')), mb_strtolower($data['recipient']))
            || ! $emailConfig->configured()) {
            throw ValidationException::withMessages(['recipient' => 'Falta configurar el servicio de correo y el destinatario de prueba autorizado antes de enviar.']);
        }
        $channel = CommunicationChannel::where('team_id', $request->user()->current_team_id)->where('channel', 'email')
            ->where('enabled', true)->where('eligibility', 'approved')->firstOrFail();
        try {
            Mail::to($data['recipient'])->send(new CommunicationMail(
                'Correo de prueba de Kronik',
                'Este es un correo de prueba enviado desde Kronik. No contiene datos de clientes.',
                $emailConfig->fromAddress(),
                'text',
                $emailConfig->resolveFromName($channel),
                $emailConfig->resolveReplyTo($channel),
            ));
            $result = 'accepted';
        } catch (\Throwable $exception) {
            $result = 'uncertain';
        }
        $activity->log(ActivityEvent::CommunicationTestSent, 'Prueba técnica de canal realizada', $channel,
            ['state' => 'test', 'result' => $result], causer: $request->user(), teamId: $channel->team_id,
            sucursalId: $request->user()->current_sucursal_id, inheritActorContext: false);

        return back()->with('communication_notice_severity', $result === 'accepted' ? 'success' : 'warn')
            ->with('success', $result === 'accepted'
                ? 'El correo de prueba fue aceptado para envío. Revisa la bandeja de entrada para confirmar su llegada.'
                : 'No pudimos confirmar si el correo salió. Revisa la configuración antes de intentarlo de nuevo.');
    }

    public function sendSmsTest(SendSmsTestRequest $request, SmsTestService $service)
    {
        $result = $service->execute(
            $request->user(),
            $request->validated('mode'),
            $request->validated('recipient_key'),
        );

        [$severity, $message] = match ($result['status']) {
            'simulated' => [
                'info',
                'La simulación se completó sin contactar al proveedor ni consumir saldo. No se envió ningún SMS.',
            ],
            'accepted' => [
                'success',
                sprintf(
                    'El proveedor aceptó el SMS de prueba para el teléfono terminado en %s. Revisa el teléfono para confirmar que haya llegado.',
                    $result['recipient_last4'],
                ),
            ],
            'failed' => [
                'error',
                'El proveedor rechazó el SMS de prueba. Revisa la conexión, el remitente o el saldo disponible antes de intentar de nuevo.',
            ],
            default => [
                'warn',
                'No fue posible confirmar si el proveedor aceptó el SMS de prueba. No se volvió a enviar automáticamente; revisa el teléfono y el proveedor antes de intentar de nuevo.',
            ],
        };

        return back()
            ->with('communication_notice_severity', $severity)
            ->with('success', $message)
            ->with('communication_sms_test_result', $result);
    }

    public function sendWhatsAppTest(SendWhatsAppTestRequest $request, ActivityLogService $activity, MetaWhatsAppTransport $transport)
    {
        $data = $request->validated();
        $allowedRecipient = config('comunicaciones.whatsapp_test_recipient');
        if (config('comunicaciones.whatsapp_test_enabled') !== true
            || ! is_string($allowedRecipient)
            || ! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $allowedRecipient)
            || ! hash_equals($allowedRecipient, $data['recipient'])) {
            throw ValidationException::withMessages(['recipient' => 'El número no está autorizado para pruebas WhatsApp en este entorno.']);
        }
        $teamId = $request->user()->current_team_id;
        $channel = CommunicationChannel::where('team_id', $teamId)->where('channel', 'whatsapp')
            ->where('provider', 'meta_cloud')->whereIn('eligibility', ['testing', 'approved'])->first();
        if (! $channel || ! filled($channel->secret)) {
            throw ValidationException::withMessages(['recipient' => 'Configura primero el canal WhatsApp de este equipo.']);
        }
        $rule = CommunicationRule::where('team_id', $teamId)->where('channel', 'whatsapp')
            ->where('event_type', $data['event_type'])->first();
        if (! $rule || $rule->external_template_status !== 'approved'
            || ! $rule->external_template_name || ! $rule->external_template_locale) {
            throw ValidationException::withMessages(['event_type' => 'Configura una plantilla WhatsApp aprobada para este evento.']);
        }
        $variables = [
            'nombre' => 'Prueba técnica',
            'fecha_vencimiento' => now()->timezone($rule->timezone)
                ->addDays($rule->lead_days ?? config('comunicaciones.default_lead_days'))->format('d/m/Y'),
        ];
        $body = strtr($rule->body, ['{nombre}' => $variables['nombre'],
            '{fecha_vencimiento}' => $variables['fecha_vencimiento']]);
        try {
            $receipt = $transport->send($channel, $rule, $data['recipient'], '', $body, $variables);
        } catch (\Throwable $exception) {
            $receipt = ['status' => 'uncertain', 'message_id' => null];
        }
        $activity->log(ActivityEvent::CommunicationTestSent, 'Prueba técnica de WhatsApp realizada', $channel,
            ['state' => 'test', 'result' => $receipt['status'], 'provider' => 'meta_cloud'],
            causer: $request->user(), teamId: $teamId,
            sucursalId: $request->user()->current_sucursal_id, inheritActorContext: false);

        return back()->with('success', match ($receipt['status']) {
            'accepted' => 'Meta aceptó la prueba WhatsApp; verifica el teléfono receptor. Esto no confirma entrega.',
            'failed' => 'Meta no aceptó la prueba WhatsApp. Revisa la plantilla, el número y la conexión antes de repetir.',
            default => 'El resultado de la prueba WhatsApp es incierto; revisa Meta antes de repetir para evitar duplicados.',
        })->with('whatsappTestMessageId', $receipt['message_id']);
    }

    public function checkConnection(Request $request, ActivityLogService $activity)
    {
        Gate::authorize('send test comunicaciones');
        $data = $request->validate(['channel' => ['required', 'in:sms,whatsapp']]);
        $channel = CommunicationChannel::where('team_id', $request->user()->current_team_id)
            ->where('channel', $data['channel'])->firstOrFail();
        if ($data['channel'] === 'sms') {
            if ($channel->provider !== 'labsmobile') {
                throw ValidationException::withMessages(['channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.']);
            }
            if (! app(LabsMobileConfiguration::class)->credentialsConfigured()) {
                throw ValidationException::withMessages(['channel' => 'Falta conectar el servicio de mensajes SMS antes de comprobar la conexión.']);
            }
            $connected = app(LabsMobileSmsTransport::class)->checkConnection();
        } else {
            $settings = json_decode($channel->secret ?? '{}', true);
            if (! is_array($settings) || collect(['token', 'api_version', 'waba_id'])->contains(fn ($key) => ! filled($settings[$key] ?? null))) {
                throw ValidationException::withMessages(['channel' => 'Configura primero las credenciales del proveedor.']);
            }
            try {
                $response = Http::timeout(10)->withToken($settings['token'])
                    ->get('https://graph.facebook.com/'.$settings['api_version'].'/'.$settings['waba_id'].'/message_templates', ['limit' => 1]);
                $connected = $response->successful() && is_array($response->json('data'));
            } catch (\Throwable $exception) {
                $connected = false;
            }
        }
        DB::transaction(function () use ($channel, $connected, $activity, $request) {
            if ($connected || $channel->channel === 'sms') {
                $channel->update(['checked_at' => $connected ? now() : null]);
            }
            $activity->log(ActivityEvent::CommunicationTestSent, 'Conexión de canal comprobada', $channel,
                ['state' => 'connection_check', 'result' => $connected ? 'accepted' : 'failed'],
                causer: $request->user(), teamId: $channel->team_id,
                sucursalId: $request->user()->current_sucursal_id, inheritActorContext: false);
        });

        return back()->with('communication_notice_severity', $connected ? 'success' : 'error')->with('success', $connected
            ? 'La conexión respondió correctamente. Esto no confirma la aprobación del canal ni la entrega de mensajes.'
            : 'No se pudo comprobar la conexión. Revisa la configuración y el estado del servicio.');
    }
}

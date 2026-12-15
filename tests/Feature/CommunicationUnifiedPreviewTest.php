<?php

use App\Mail\CommunicationMail;
use App\Models\Activity;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Communications\NotificationTemplateService;
use App\Services\Documentos\DocumentoRenderService;
use App\Services\Mail\SystemMailCatalog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
});

function createActiveTemplate(string $channel, array $overrides = []): NotificationTemplate
{
    $service = app(NotificationTemplateService::class);
    $template = $service->create(array_replace([
        'key' => $channel.'-'.uniqid(),
        'name' => $channel === 'email' ? 'Aviso de pago correo' : 'Aviso de pago SMS',
        'description' => 'Plantilla QA',
        'event_type' => 'payment_received',
        'channel' => $channel,
        'format' => 'text',
        'subject' => $channel === 'email' ? 'Hola {nombre}, pago confirmado' : null,
        'body' => 'Hola {nombre}, tu fecha de pago es {fecha_pago}.',
        'change_summary' => 'Versión inicial',
    ], $overrides));
    $service->activate($template->versions()->sole());

    return $template->fresh(['activeVersion']);
}

test('correos del sistema se consultan en solo lectura con read plantillas-notificaciones sin crear usuarios ni tokens', function () {
    $admin = actingAsSuperAdmin();
    $reader = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    grantTeamPermissions($reader, $reader->currentTeam, ['read plantillas-notificaciones']);
    config(['app.name' => 'Kronik QA']);

    $userCountBefore = User::count();
    $activityCountBefore = Activity::count();

    $this->actingAs($reader)
        ->get(route('notificaciones.index', ['origen' => 'sistema', 'correo_sistema' => 'recuperacion']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('origin', 'sistema')
            ->where('selectedSystemMail', 'recuperacion')
            ->has('systemMails', 3)
            ->where('systemMails.0.key', 'invitacion')
            ->where('systemMails.1.key', 'recuperacion')
            ->where('systemMails.2.key', 'verificacion'));

    foreach (SystemMailCatalog::KEYS as $key) {
        $response = $this->actingAs($reader)
            ->getJson(route('notificaciones.system.preview', $key))
            ->assertOk();

        expect((string) $response->headers->get('Cache-Control'))->toContain('private', 'no-store');

        $payload = $response->json();
        expect($payload['key'])->toBe($key)
            ->and(html_entity_decode($payload['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toContain(
                'http-equiv="Content-Security-Policy"',
                "script-src 'none'",
                'Kronik QA',
                'Andrea Martínez',
                'preview.example.invalid',
                'SOLO-VISTA-PREVIA',
            )
            ->not->toContain('signature=')
            ->and($payload['text'])->toContain('Andrea Martínez', 'preview.example.invalid');
    }

    $this->actingAs($reader)
        ->getJson(route('notificaciones.system.preview', 'inexistente'))
        ->assertNotFound();

    expect(User::count())->toBe($userCountBefore)
        ->and(Activity::count())->toBe($activityCountBefore);

    $unauthorized = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    $this->actingAs($unauthorized)
        ->getJson(route('notificaciones.system.preview', 'invitacion'))
        ->assertForbidden();

    expect(User::count())->toBe($userCountBefore + 1)
        ->and(Activity::count())->toBe($activityCountBefore);
    Mail::assertNothingSent();
});

test('los archivos muertos de invitación de equipo de Jetstream fueron retirados y sus rutas siguen en 404', function () {
    expect(file_exists(resource_path('views/emails/team-invitation.blade.php')))->toBeFalse()
        ->and(file_exists(app_path('Actions/Jetstream/InviteTeamMember.php')))->toBeFalse();

    $admin = actingAsSuperAdmin();
    $this->actingAs($admin)->get('/team-invitations/999')->assertNotFound();
    $this->actingAs($admin)->delete('/team-invitations/999')->assertNotFound();
});

test('la vista previa de Pruebas funciona en solo lectura para Correo, SMS y WhatsApp sin datos reales ni PDF', function () {
    $admin = actingAsSuperAdmin();
    $this->actingAs($admin);
    $this->app->bind(DocumentoRenderService::class, fn () => throw new RuntimeException('No debe invocar PDF'));

    $realClient = Cliente::factory()->create([
        'sucursal_id' => $admin->current_sucursal_id,
        'primer_nombre' => 'ClienteConfidencial',
        'email' => 'privado@cliente.test',
    ]);

    CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'from_name' => 'Atención Financiera',
        'reply_to' => 'respuestas@equipo.test',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    $htmlTemplate = createActiveTemplate('email', [
        'name' => 'Pago HTML',
        'format' => 'html',
        'subject' => 'Confirmación para {nombre}',
        'body' => '<p>Hola <strong>{nombre}</strong>, pago recibido el {fecha_pago} por {monto} ({folio_credito}).</p>',
    ]);
    $longSmsTemplate = createActiveTemplate('sms', [
        'name' => 'SMS Largo',
        'body' => str_repeat('Hola {nombre} ', 30),
    ]);
    CommunicationRule::create([
        'team_id' => $admin->current_team_id,
        'event_type' => 'upcoming_due',
        'channel' => 'whatsapp',
        'enabled' => false,
        'lead_days' => 3,
        'timezone' => 'America/Mexico_City',
        'window_start' => '09:00:00',
        'window_end' => '20:00:00',
        'daily_limit' => 2,
        'body' => 'Hola {nombre}, tu pago vence el {fecha_vencimiento}.',
        'external_template_name' => 'recordatorio_pago',
        'external_template_locale' => 'es_MX',
        'external_template_status' => 'approved',
    ]);

    $reader = User::factory()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    $admin->currentTeam->users()->attach($reader, ['role' => 'editor']);
    $reader->forceFill(['current_team_id' => $admin->current_team_id])->save();
    grantTeamPermissions($reader, $admin->currentTeam, ['read comunicaciones']);

    $activityBefore = Activity::count();

    config([
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.test_recipient' => 'privado.qa@example.test',
    ]);
    $this->actingAs($reader)
        ->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canTest', false)
            ->where('testRecipient', null)
            ->where('emailTest.recipient', null));

    // 1. Correo HTML con datos de ejemplo ficticios
    $emailSampleResponse = $this->actingAs($reader)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'email',
        'source_mode' => 'template',
        'notification_template_id' => $htmlTemplate->id,
        'render_mode' => 'sample',
    ])->assertOk();
    expect((string) $emailSampleResponse->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $emailSample = $emailSampleResponse->json();

    expect($emailSample['format'])->toBe('html')
        ->and($emailSample['subject'])->toBe('Confirmación para María')
        ->and($emailSample['html'])->toContain('http-equiv="Content-Security-Policy"', 'María', '30/11/2026')
        ->not->toContain($realClient->primer_nombre, $realClient->email)
        ->and($emailSample['envelope']['from_name'])->toBe('Atención Financiera')
        ->and($emailSample['envelope']['reply_to'])->toBe('respuestas@equipo.test');

    // 2. Correo HTML con marcadores sin sustituir
    $emailPlaceholders = $this->actingAs($reader)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'email',
        'source_mode' => 'template',
        'notification_template_id' => $htmlTemplate->id,
        'render_mode' => 'placeholders',
    ])->assertOk()->json();

    expect($emailPlaceholders['subject'])->toBe('Confirmación para {nombre}')
        ->and($emailPlaceholders['html'])->toContain('{nombre}', '{fecha_pago}', '{monto}', '{folio_credito}');

    // 3. SMS largo detecta exceso de 2 segmentos
    $smsLong = $this->actingAs($reader)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'sms',
        'source_mode' => 'template',
        'notification_template_id' => $longSmsTemplate->id,
        'render_mode' => 'sample',
    ])->assertOk()->json();

    expect($smsLong['measurement']['exceeds_limit'])->toBeTrue()
        ->and($smsLong['measurement']['segments'])->toBeGreaterThan(2);

    // 4. WhatsApp previsualiza la regla local sin llamar a Meta
    $whatsapp = $this->actingAs($reader)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'whatsapp',
        'event_type' => 'upcoming_due',
        'render_mode' => 'sample',
    ])->assertOk()->json();

    expect($whatsapp['available'])->toBeTrue()
        ->and($whatsapp['body'])->toBe('Hola María, tu pago vence el 30/11/2026.')
        ->and($whatsapp['meta_template']['name'])->toBe('recordatorio_pago');

    // 5. Plantilla incompatible o sin permiso falla cerrado en español
    $errorResp = $this->actingAs($reader)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'sms',
        'source_mode' => 'template',
        'notification_template_id' => $htmlTemplate->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('notification_template_id');
    expect($errorResp->getContent())->not->toContain('validation.');

    $noAccess = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    $this->actingAs($noAccess)->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'email',
        'source_mode' => 'default',
    ])->assertForbidden();

    expect(Activity::count())->toBe($activityBefore)
        ->and(CommunicationDelivery::count())->toBe(0);
    Mail::assertNothingSent();
});

test('la prueba controlada de Correo admite testing o approved sin activar el canal y envía plantilla HTML activa', function () {
    $admin = actingAsSuperAdmin();
    $this->actingAs($admin);

    config([
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@financiera.test',
        'mail.from.name' => 'Kronik QA',
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.send_enabled' => false,
        'comunicaciones.test_recipient' => 'qa.destino@example.test',
    ]);

    // Sin registro de canal: emailTest expone bloqueo exacto y rechaza envío
    $this->get(route('comunicaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('emailTest.can_send', false)
            ->where('emailTest.channel_setup_required', true)
            ->where('emailTest.blockers.0', 'Primero guarda el canal de correo en la pestaña Canales.'));

    $channel = CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'from_name' => 'Soporte Pruebas',
        'reply_to' => 'respuestas@gmail.com',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    // En testing + enabled=false: emailTest listo (paridad con SMS)
    $this->get(route('comunicaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('emailTest.can_send', true)
            ->where('emailTest.blockers', [])
            ->where('emailTest.from_name', 'Soporte Pruebas')
            ->where('emailTest.reply_to', 'respuestas@gmail.com'));

    $template = createActiveTemplate('email', [
        'name' => 'Confirmación HTML',
        'format' => 'html',
        'subject' => 'Recibimos tu pago, {nombre}',
        'body' => '<p>Gracias <strong>{nombre}</strong>.</p>',
    ]);
    $activeVersionId = $template->activeVersion->id;

    $this->post(route('comunicaciones.test'), [
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'recipient' => 'qa.destino@example.test',
        'notification_template_id' => $template->id,
        'render_mode' => 'sample',
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', 'success');

    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) {
        return $mail->messageFormat === 'html'
            && $mail->messageSubject === 'Recibimos tu pago, María'
            && str_contains($mail->messageBody, 'María')
            && $mail->hasFrom('avisos@financiera.test', 'Soporte Pruebas')
            && $mail->hasReplyTo('respuestas@gmail.com');
    });

    $activity = Activity::where('event', 'communication.test_sent')->sole();
    expect($activity->properties->get('state'))->toBe('test_template')
        ->and($activity->properties->get('related'))->toBe([
            'type' => 'notification_template_version',
            'id' => $activeVersionId,
        ])
        ->and($activity->properties->toJson())
        ->not->toContain('qa.destino@example.test', 'Recibimos tu pago', 'María', 'respuestas@gmail.com');

    // En rejected o unverified bloquea el envío
    $channel->update(['eligibility' => 'rejected']);
    Mail::fake();
    $this->post(route('comunicaciones.test'), [
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'recipient' => 'qa.destino@example.test',
    ])->assertSessionHasErrors('channel');
    Mail::assertNothingSent();
});

test('las pruebas SMS admiten plantilla activa válida y bloquean plantillas que superan dos segmentos', function () {
    $admin = actingAsSuperAdmin();
    $this->actingAs($admin);

    config([
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.send_enabled' => false,
        'comunicaciones.sms.username' => 'qa@labsmobile.test',
        'comunicaciones.sms.token' => 'token-qa',
        'comunicaciones.sms.sender' => '22435',
        'comunicaciones.sms.rate_cache_store' => 'array',
        'comunicaciones.sms_test.recipients' => ['+529991234567'],
        'comunicaciones.sms_test.max_attempts' => 5,
        'comunicaciones.sms_test.window_minutes' => 60,
    ]);

    CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    $validTemplate = createActiveTemplate('sms', [
        'name' => 'SMS Pago Corto',
        'body' => 'Hola {nombre}, tu pago del {fecha_pago} quedo confirmado.',
    ]);
    $tooLongTemplate = createActiveTemplate('sms', [
        'name' => 'SMS Excedido',
        'body' => str_repeat('Mensaje largo con {nombre} ', 20),
    ]);

    // 1. Plantilla que supera 2 segmentos bloquea simulación y envío real sin llamar HTTP
    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'simulated',
        'notification_template_id' => $tooLongTemplate->id,
        'render_mode' => 'sample',
    ])->assertSessionHasErrors('notification_template_id');

    expect(Activity::where('event', 'communication.sms_test_executed')->count())->toBe(0);

    // 2. Plantilla válida en modo simulado con placeholders funciona sin HTTP y audita sin texto
    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'simulated',
        'notification_template_id' => $validTemplate->id,
        'render_mode' => 'placeholders',
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_sms_test_result.source', 'template')
        ->assertSessionHas('communication_sms_test_result.template_name', 'SMS Pago Corto');

    $simAudit = Activity::where('event', 'communication.sms_test_executed')->latest('id')->first();
    expect($simAudit->properties->get('state'))->toBe('simulated_template')
        ->and($simAudit->properties->get('related')['type'] ?? null)->toBe('sms_test')
        ->and($simAudit->properties->toJson())->not->toContain('Hola', 'quedo confirmado', '9991234567');

    // 3. Plantilla válida en modo real envía el texto renderizado a LabsMobile
    $recipientKey = app(\App\Services\Communications\LabsMobileConfiguration::class)->authorizedTestRecipients()[0]['key'];
    Http::fake(function ($request) {
        $payload = $request->data();
        expect($payload['message'])->toBe('Hola María, tu pago del 30/11/2026 quedo confirmado.');

        return Http::response([
            'code' => '0',
            'subid' => $payload['subid'],
            'message' => 'OK',
        ], 200);
    });

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipientKey,
        'notification_template_id' => $validTemplate->id,
        'render_mode' => 'sample',
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_sms_test_result.status', 'accepted')
        ->assertSessionHas('communication_sms_test_result.template_name', 'SMS Pago Corto');
});

test('TemplateHtmlView::withStrictCsp reemplaza CSP permisiva y COMMUNICATIONS_TEST_RECIPIENT malformado falla cerrado', function () {
    $htmlView = app(\App\Services\TemplateHtmlView::class);
    $laxDoc = '<!doctype html><html><head><meta http-equiv="Content-Security-Policy" content="script-src *"></head><body>http-equiv="Content-Security-Policy"</body></html>';
    $hardened = html_entity_decode($htmlView->withStrictCsp($laxDoc), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    expect($hardened)->toContain(\App\Services\TemplateHtmlView::STRICT_CSP)
        ->not->toContain('script-src *');

    $admin = actingAsSuperAdmin();
    $this->actingAs($admin);
    config([
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@financiera.test',
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.test_recipient' => 'correo-malformado',
    ]);
    CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    $this->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('testRecipient', null)
            ->where('emailTest.can_send', false)
            ->where('emailTest.recipient', null)
            ->where('emailTest.blockers.0', 'Falta configurar un destinatario autorizado para pruebas de correo.'));

    $this->postJson(route('comunicaciones.test.preview'), [
        'channel' => 'email',
        'source_mode' => 'template',
        'notification_template_id' => 0,
    ])->assertUnprocessable()
        ->assertJsonPath('errors.notification_template_id.0', 'Selecciona una plantilla activa válida.');
});
